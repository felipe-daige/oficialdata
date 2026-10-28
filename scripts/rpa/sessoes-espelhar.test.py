import importlib.util
from pathlib import Path
import unittest
import os
import subprocess
import tempfile

spec = importlib.util.spec_from_file_location('espelho', Path(__file__).with_name('sessoes-espelhar.py'))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class EspelhoTest(unittest.TestCase):
    def setUp(self):
        self.ts = '2026-10-28T01:30:00Z'
        self.agora = mod.instante(self.ts) + 30
        self.linha = {'estado': 'VIVO', 'ultimaLeitura': self.ts, 'leituras': 12}

    def test_dono_unico_e_horario_original_sem_dados_privados(self):
        fontes = {'oficialdata-rpa-1': {'jucese': {**self.linha, 'estado': 'CAIU'}},
                  'rpa-login-humano-diagnostico': {'jucese': {**self.linha, 'cookie': 'segredo'}}}
        self.assertEqual(mod.combinar({}, fontes, self.agora), {'jucese': self.linha})

    def test_falha_de_transporte_nao_renova_vivo_antigo(self):
        anterior = {'jucese': self.linha}
        self.assertEqual(mod.combinar(anterior, {}, self.agora + 3600), anterior)

    def test_rejeita_futuro_sem_fuso_e_regressao(self):
        anterior = {'jucese': self.linha}
        for ts in ['2026-10-29T00:00:00Z', '2026-10-28T01:30:00', 'invalido', '2026-10-27T00:00:00Z']:
            fonte = {'rpa-login-humano-diagnostico': {'jucese': {**self.linha, 'ultimaLeitura': ts}}}
            self.assertEqual(mod.combinar(anterior, fonte, self.agora), anterior)

    def test_pausa_nao_vira_expirada_e_nao_importa_alvo_estranho(self):
        fonte = {'rpa-login-humano-diagnostico': {'jucese': {**self.linha, 'estado': 'AGUARDANDO_INTERVENCAO_HUMANA'}}}
        r = mod.combinar({'qualquer': self.linha}, fonte, self.agora)
        self.assertEqual(list(r), ['jucese'])
        self.assertEqual(r['jucese']['estado'], 'INDEFINIDO')
        self.assertEqual(r['jucese']['ultimaLeitura'], self.ts)


class LancadorTest(unittest.TestCase):
    def test_produtores_exclusivos_e_preservacao_de_processo_vivo(self):
        script = Path(__file__).with_name('govbr-manter-seguro.sh').resolve()
        with tempfile.TemporaryDirectory() as tmp:
            fake = Path(tmp, 'docker')
            fake.write_text('''#!/usr/bin/env python3
import os,sys,json
a=sys.argv[1:]
with open(os.environ['LOG_DOCKER'],'a') as f:f.write(json.dumps(a)+'\\n')
if 'test' in a and '-f' in a:
    p=a[-1];ok=p.endswith('govbr-adotado') or (os.environ['MODO']=='ccc' and p.endswith('ccc-central-adotado')) or (os.environ['MODO']=='central' and p.endswith('espelho-central-adotado'))
    sys.exit(0 if ok else 1)
if 'pgrep' in a:sys.exit(0 if os.environ['ATIVO']=='1' else 1)
if '-i' in a:sys.stdin.read()
''')
            fake.chmod(0o755)
            log = Path(tmp, 'chamadas')
            for modo, alvos in [('legado','jucees,jucese,jucemg,ccc,pdpjprocessos,pdpjseeu'),
                                ('ccc','jucees,jucese,jucemg,pdpjprocessos,pdpjseeu'),
                                ('central','jucemg,pdpjprocessos,pdpjseeu')]:
                env = {**os.environ, 'PATH': tmp+os.pathsep+os.environ['PATH'],
                       'MODO': modo, 'ATIVO': '0', 'LOG_DOCKER': str(log)}
                log.write_text('')
                subprocess.run(['bash',str(script)],env=env,stdin=subprocess.DEVNULL,check=True,capture_output=True)
                chamadas = log.read_text()
                self.assertIn('GOVBR_ALVOS='+alvos, chamadas)
                if modo == 'central':self.assertIn('GOVBR_ESPELHO=/estado/govbr-manter/espelho-principal.json',chamadas)
                log.write_text('')
                subprocess.run(['bash',str(script)],env={**env,'ATIVO':'1'},stdin=subprocess.DEVNULL,check=True,capture_output=True)
                self.assertNotIn('"-d"',log.read_text())


if __name__ == '__main__':
    unittest.main()
