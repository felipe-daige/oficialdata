"""Watchdog real com Docker/SMTP simulados e estado temporário: nenhum envio externo."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

SCRIPT = Path(__file__).resolve().parents[2] / 'scripts/telemetria/telemetria-alerta.sh'


class SchedulerWatchdogTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix='saude-watchdog-')
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.now = 1792122000
        self.signal = self.root / 'scheduler.timestamp'
        self.sent = self.root / 'envios.txt'
        self.bin = self.root / 'bin'
        self.bin.mkdir()
        self.env = {**os.environ, 'PATH': f"{self.bin}:{os.environ['PATH']}",
                    'TELEMETRIA_DIR': str(self.root), 'TELEMETRIA_ESTADO_DIR': str(self.root),
                    'TELEMETRIA_BATIMENTO_SCHEDULER': str(self.signal),
                    'TELEMETRIA_PROC_STAT': str(self.root / 'proc-stat'),
                    'TELEMETRIA_ENVIO_SIMULADO': str(self.sent)}
        (self.root / 'proc-stat').write_text('cpu 100 0 20 1000 0 0 0 0 0\n')
        docker = self.bin / 'docker'
        docker.write_text('''#!/bin/bash
case "$1" in
 info) exit 0 ;;
 ps)
   for arg in "$@"; do
     case "$arg" in label=com.docker.compose.service=*) service=${arg#*=}; service=${service#*=} ;; esac
   done
   [ "${service:-}" = "${FAKE_DOWN:-none}" ] || echo "${service:-all}" ;;
 inspect)
   case "$*" in
     *NanoCpus*) echo 'rpa 0' ;;
     *State.Running*) echo true ;;
     *) echo healthy ;;
   esac ;;
 stats) echo 'simulado' ;;
esac
''')
        docker.chmod(0o755)
        curl = self.bin / 'curl'
        curl.write_text("#!/bin/sh\necho 'SMTP real proibido' >&2\nexit 99\n")
        curl.chmod(0o755)
        self.signal.write_text(str(self.now))

    def run_watchdog(self, dry=False):
        self.env['TELEMETRIA_AGORA'] = str(self.now)
        for name in ['pressure.tsv', 'containers.tsv']:
            path = self.root / name
            path.touch()
            os.utime(path, (self.now, self.now))
        return subprocess.run(['bash', str(SCRIPT), *(['--seco'] if dry else [])],
                              env=self.env, capture_output=True, text=True, check=True, timeout=30).stdout

    def test_fresh_tick_is_healthy(self):
        self.assertNotIn('scheduler_sem_batimento', self.run_watchdog(dry=True))

    def test_absent_stale_invalid_and_future_signal_are_failures(self):
        for value in [None, str(self.now - 300), 'ilegivel', '', str(self.now + 1), '9' * 32]:
            with self.subTest(value=value):
                self.signal.unlink(missing_ok=True)
                if value is not None:
                    self.signal.write_text(value)
                self.assertIn('scheduler_sem_batimento', self.run_watchdog(dry=True))

    def test_persistent_failure_reminds_after_six_hours_and_recovers(self):
        self.signal.write_text(str(self.now - 301))
        self.run_watchdog()
        self.run_watchdog()
        subject = '=== [CRITICO] VPS OficialData: scheduler_sem_batimento'
        self.assertEqual(self.sent.read_text().count(subject), 1)
        self.now += 21601
        self.run_watchdog()
        self.assertEqual(self.sent.read_text().count(subject), 2)
        self.signal.write_text(str(self.now))
        self.run_watchdog()
        self.run_watchdog()
        self.assertEqual(self.sent.read_text().count('=== [OK] VPS OficialData: scheduler_sem_batimento normalizou'), 1)

    def test_invalid_signal_never_announces_recovery(self):
        self.signal.unlink()
        self.run_watchdog()
        self.signal.write_text('invalido')
        self.run_watchdog()
        self.assertNotIn('scheduler_sem_batimento normalizou', self.sent.read_text())

    def test_each_executor_and_api_worker_are_watched(self):
        for service in ['worker-api', 'rpa-onr', 'rpa-sigef', 'rpa-ceat', 'rpa-cjf', 'rpa-crf', 'telegram']:
            with self.subTest(service=service):
                self.env['FAKE_DOWN'] = service
                output = self.run_watchdog(dry=True)
                self.assertIn('container_fora', output)
                self.assertIn(service, output)

    def test_dry_mode_never_sends_or_changes_incident_state(self):
        self.run_watchdog()
        state = (self.root / 'alerta.state').read_bytes()
        sent = self.sent.read_bytes() if self.sent.exists() else b''
        self.signal.unlink()
        self.run_watchdog(dry=True)
        self.assertEqual((self.root / 'alerta.state').read_bytes(), state)
        self.assertEqual(self.sent.read_bytes() if self.sent.exists() else b'', sent)


if __name__ == '__main__':
    unittest.main()
