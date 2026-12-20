#!/usr/bin/env python3
"""Resumo semanal da VPS por e-mail.

Duas funções, de propósito:

1. É o interruptor de homem morto. Se este e-mail PARAR de chegar, o canal de alerta quebrou —
   sem ele, silêncio é ambíguo (ou está tudo bem, ou o vigia morreu e ninguém percebeu).
2. Entrega o dado de calibragem do cgroup na caixa de entrada, sem precisar entrar na VPS.

Roda semanalmente via telemetria-resumo.timer. Lê os .tsv do coletor, inclusive os rotacionados
(logrotate roda diário, então uma janela de 7 dias mora em ~7 arquivos, a maioria .gz).
"""

import glob
import gzip
import math
import os
import smtplib
import ssl
import sys
from collections import Counter
from datetime import datetime, timedelta
from email.message import EmailMessage

DIR = "/var/log/telemetria"
ENV_PROD = "/var/www/html/oficialdata/.env"
DESTINO = "felipedaige@gmail.com"
DIAS = 7
SMTP_HOST, SMTP_PORT = "smtp.hostinger.com", 587

CGROUP_USUARIO = "/sys/fs/cgroup/user.slice/user-0.slice"


def limite_cgroup_mb(nome):
    """Lê o limite efetivo do kernel; configuração operacional não pode ficar hardcoded."""
    try:
        with open(f"{CGROUP_USUARIO}/{nome}") as arquivo:
            valor = arquivo.read().strip()
        return None if valor == "max" else round(int(valor) / 1048576)
    except (OSError, ValueError):
        return None


def le_env(chave):
    with open(ENV_PROD) as f:
        for linha in f:
            if linha.startswith(chave + "="):
                return linha.split("=", 1)[1].strip().strip('"')
    return ""


def linhas(base):
    """Todas as linhas de base.tsv + rotacionados, mais velho primeiro."""
    for caminho in sorted(glob.glob(f"{DIR}/{base}.tsv*"), reverse=True):
        abrir = gzip.open if caminho.endswith(".gz") else open
        try:
            with abrir(caminho, "rt", errors="replace") as f:
                yield from f
        except OSError:
            continue


def recentes(base, corte):
    """Linhas cujo primeiro campo é um timestamp dentro da janela."""
    for linha in linhas(base):
        campos = linha.rstrip("\n").split("\t")
        if not campos or not campos[0]:
            continue
        try:
            quando = datetime.fromisoformat(campos[0])
        except ValueError:
            continue
        if quando >= corte:
            yield quando, campos


def pct(valores, p):
    if not valores:
        return 0
    ordenados = sorted(valores)
    i = min(len(ordenados) - 1, int(round((p / 100) * (len(ordenados) - 1))))
    return ordenados[i]


def main():
    agora = datetime.now().astimezone()
    corte = agora - timedelta(days=DIAS)
    out = []
    a = out.append

    a(f"Janela: {corte:%d/%m %H:%M} a {agora:%d/%m %H:%M}  ({DIAS} dias)")
    a("")

    # --- slices: o dado que calibra o cgroup ---------------------------------
    sys_mem, usr_mem, usr_swap, disponivel, memoria_somada = [], [], [], [], []
    high_hits, max_hits, oom_kills = [], [], []
    global_oom_kills = []
    primeira_global_oom = None
    primeira = None
    for quando, c in recentes("slices", corte):
        if len(c) < 10:
            continue
        try:
            sys_mb, usr_mb = int(c[1]), int(c[3])
            sys_mem.append(sys_mb); usr_mem.append(usr_mb); usr_swap.append(int(c[4]))
            memoria_somada.append(sys_mb + usr_mb)
            high_hits.append(int(c[5])); max_hits.append(int(c[6])); oom_kills.append(int(c[7]))
            disponivel.append(int(c[8]))
        except ValueError:
            continue
        if len(c) >= 11:
            try:
                global_oom_kills.append(int(c[10]))
                if primeira_global_oom is None or quando < primeira_global_oom:
                    primeira_global_oom = quando
            except ValueError:
                pass
        if primeira is None or quando < primeira:
            primeira = quando

    if not usr_mem:
        a("SEM DADO DE SLICE NA JANELA.")
        a("O coletor grava slices.tsv desde 2026-08-14; no primeiro resumo isso é esperado.")
        a("Se aparecer depois disso, telemetria-coleta.timer parou — conferir com:")
        a("  systemctl status telemetria-coleta.timer")
    else:
        amostras = len(usr_mem)
        # O esperado sai da idade do dado, nao da janela cheia: slices.tsv nasceu em 2026-08-14,
        # e cobrar 7 dias de um arquivo de 3 minutos daria "buraco na coleta" toda semana ate
        # o historico encher. Buraco de verdade e ausencia DENTRO do periodo ja coberto.
        minutos_cobertos = max(1, int((agora - primeira).total_seconds() // 60) + 1)
        esperado = min(minutos_cobertos, DIAS * 24 * 60)
        a(f"AMOSTRAS: {amostras} em {esperado} min cobertos ({100 * amostras // esperado}%)")
        if esperado < DIAS * 24 * 60 * 0.9:
            a(f"  janela ainda enchendo — coleta por fatia comecou em {primeira:%d/%m %H:%M}")
        elif amostras < esperado * 0.9:
            a("  ATENCAO: buraco na coleta. Ou a maquina ficou fora do ar, ou o coletor falhou.")
        a("")
        a("MEMORIA POR FATIA (MB)")
        a(f"  user-0.slice (sessoes/SSH)  pico {max(usr_mem)}  p95 {pct(usr_mem,95)}  mediana {pct(usr_mem,50)}")
        a(f"  system.slice (producao)     pico {max(sys_mem)}  p95 {pct(sys_mem,95)}  mediana {pct(sys_mem,50)}")
        a(f"  soma das duas fatias        pico {max(memoria_somada)}  p95 {pct(memoria_somada,95)}")
        a(f"  swap do user-0.slice        pico {max(usr_swap)}  mediana {pct(usr_swap,50)}")
        a(f"  RAM disponivel              minimo {min(disponivel)}  mediana {pct(disponivel,50)}")
        a("")
        a("FREIO DE CGROUP")
        a(f"  acionamentos do MemoryHigh na janela: {max(high_hits) - min(high_hits)}")
        a(f"  batidas no MemoryMax (teto duro):     {max(max_hits) - min(max_hits)}")
        a(f"  processos mortos por OOM na slice:    {max(oom_kills) - min(oom_kills)}")
        if global_oom_kills:
            a(f"  processos mortos por OOM global:      {max(global_oom_kills) - min(global_oom_kills)}")
            a(f"  cobertura do contador global desde:   {primeira_global_oom:%d/%m %H:%M}")
        else:
            a("  OOM global: ainda sem coluna no período; instrumentação começou em 23/08")
        a("")

        # Calibragem. O ponto delicado: a distribuicao esta CENSURADA pelo proprio freio.
        p95 = pct(usr_mem, 95)
        high_atual_mb = limite_cgroup_mb("memory.high")
        max_atual_mb = limite_cgroup_mb("memory.max")
        a("CALIBRAGEM DO MemoryHigh")
        a(f"  hoje (lido do kernel): MemoryHigh={high_atual_mb or 'sem limite'} MB, MemoryMax={max_atual_mb or 'sem limite'} MB")
        if high_atual_mb is None:
            a("  sem MemoryHigh finito; não há teto suave para calibrar.")
        elif amostras < 2880:
            # 2 dias de minuto a minuto. Abaixo disso o p95 e ruido: uma tarde atipica de
            # trabalho vira "o percentil", e mexer em teto de memoria com base nisso e pior
            # que nao mexer.
            a(f"  amostras insuficientes ({amostras}; precisa de ~2880 = 2 dias) para recomendar.")
            a(f"  observado ate agora: p95 {p95} MB, pico {max(usr_mem)} MB.")
        elif p95 >= high_atual_mb * 0.97:
            a(f"  p95 ({p95} MB) esta COLADO no teto: a demanda real nao e observavel, o freio")
            a("  a esta suprimindo. Nao afrouxar por causa disso — e sinal de que ha sessao demais")
            a("  para a caixa, nao de que o teto esta apertado.")
        else:
            folga = high_atual_mb - p95
            candidato = math.ceil((p95 + 256) / 128) * 128
            a(f"  p95 ({p95} MB) esta {folga} MB abaixo do teto: folga real, nao censura.")
            a(f"  candidato para revisão: ~{candidato} MB (p95 + pelo menos 256 MB de margem).")
            a("  Nao aplicar automaticamente: cruzar com OOM global e picos simultaneos da producao.")
        a("")

    # --- pressao: quanto a maquina parou de verdade --------------------------
    mem_full, minutos_ruins = [], 0
    for _, c in recentes("pressure", corte):
        if len(c) < 13:
            continue
        try:
            v = float(c[9])   # memory full avg10
        except ValueError:
            continue
        mem_full.append(v)
        if v > 5.0:
            minutos_ruins += 1
    if mem_full:
        a("PRESSAO DE MEMORIA (% do tempo com tudo parado)")
        a(f"  pico {max(mem_full):.2f}%   p95 {pct(mem_full,95):.2f}%   minutos acima de 5%: {minutos_ruins}")
        a("")

    # --- quem consumiu -------------------------------------------------------
    picos = {}
    for _, c in recentes("topmem", corte):
        if len(c) < 5:
            continue
        try:
            rss = int(c[3])
        except ValueError:
            continue
        nome = c[1]
        if rss > picos.get(nome, 0):
            picos[nome] = rss
    if picos:
        a("MAIOR CONSUMIDOR POR NOME (pico de RSS na janela, MB)")
        for nome, rss in sorted(picos.items(), key=lambda kv: -kv[1])[:8]:
            a(f"  {rss:>6}  {nome}")
        a("")

    # --- alertas disparados --------------------------------------------------
    enviados = []
    caminho_log = f"{DIR}/alerta.log"
    if os.path.exists(caminho_log):
        with open(caminho_log, errors="replace") as f:
            for linha in f:
                campos = linha.rstrip("\n").split("\t")
                # So linhas ENVIO: o proprio resumo grava RESUMO no mesmo log, e sem este
                # filtro ele se contava como alerta disparado.
                if len(campos) < 4 or campos[1] != "ENVIO":
                    continue
                try:
                    if datetime.fromisoformat(campos[0]) >= corte:
                        enviados.append((campos[0], campos[3]))
                except ValueError:
                    continue
    a(f"ALERTAS ENVIADOS NA JANELA: {len(enviados)}")
    if enviados:
        a("  por assunto:")
        for assunto, quantidade in Counter(assunto for _, assunto in enviados).most_common():
            a(f"    {quantidade:>4}  {assunto}")
        a("  últimos 15:")
    for quando, assunto in enviados[-15:]:
        a(f"    {quando[:16].replace('T',' ')}  {assunto}")
    if not enviados:
        a("  nenhum — nada passou de limiar.")
    a("")

    a("-" * 68)
    a("Este resumo tambem serve de prova de vida do canal de alerta.")
    a("Se ele parar de chegar toda semana, o alerta quebrou — conferir:")
    a("  systemctl list-timers 'telemetria-*'")
    a("  sudo /usr/local/bin/telemetria-alerta.sh --teste")
    a("Manual: /var/www/html/oficialdata/docs/operacao/observabilidade.md")

    corpo = "\n".join(out)

    # `--seco` imprime e nao envia: serve para conferir o conteudo sem gastar e-mail.
    if "--seco" in sys.argv:
        print(corpo)
        return 0

    usuario, senha = le_env("MAIL_USERNAME"), le_env("MAIL_PASSWORD")
    remetente = le_env("MAIL_FROM_ADDRESS") or usuario
    if not usuario or not senha:
        print("credencial SMTP ausente", file=sys.stderr)
        return 1

    msg = EmailMessage()
    msg["From"] = f"Telemetria OficialData <{remetente}>"
    msg["To"] = DESTINO
    msg["Subject"] = f"[RESUMO] VPS OficialData — 7 dias ate {agora:%d/%m}"
    msg.set_content(corpo)

    with smtplib.SMTP(SMTP_HOST, SMTP_PORT, timeout=45) as s:
        s.starttls(context=ssl.create_default_context())
        s.login(usuario, senha)
        s.send_message(msg)

    with open(caminho_log, "a") as f:
        f.write(f"{agora.isoformat()}\tRESUMO\trc=0\tsemanal\n")
    print(f"resumo enviado para {DESTINO}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
