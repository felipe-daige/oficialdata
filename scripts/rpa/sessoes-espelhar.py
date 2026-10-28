#!/usr/bin/env python3
"""Transporta medições existentes ao espelho do vigia; não acessa Chrome ou portais."""
import datetime
import fcntl
import json
import subprocess
import sys

DESTINO = '/dados/app/private/rpa/govbr-manter/status.json'
PRODUTORES = (
    ('oficialdata-rpa-1', ('jucemg', 'pdpjprocessos', 'pdpjseeu')),
    ('rpa-humano-ccc', ('ccc',)),
    ('rpa-login-humano-diagnostico', ('jucese',)),
    ('rpa-humano-jucees', ('jucees',)),
)
CAMPOS = ('estado', 'ultimaLeitura', 'vivoDesde', 'falhaDesde', 'reentradas', 'leituras')
ESTADOS = {'VIVO', 'CAIU', 'SEM_CHROME', 'INICIANDO', 'INDEFINIDO', 'TRAVADA',
           'BLOQUEADO', 'ERRO_REDE', 'ACESSO_RECUSADO', 'AGUARDANDO_INTERVENCAO_HUMANA'}


def instante(valor):
    if not isinstance(valor, str):
        raise ValueError('Horário ausente')
    data = datetime.datetime.fromisoformat(valor.replace('Z', '+00:00'))
    if data.tzinfo is None:
        raise ValueError('Horário sem fuso')
    return data.timestamp()


def combinar(anterior, leituras, agora):
    """Dono único por alvo; falha de transporte conserva o horário antigo para silêncio."""
    saida = {}
    for container, alvos in PRODUTORES:
        leitura = leituras.get(container, {})
        for alvo in alvos:
            candidato = leitura.get(alvo)
            antigo = anterior.get(alvo)
            for linha in (candidato, antigo):
                if not isinstance(linha, dict) or linha.get('estado') not in ESTADOS:
                    continue
                try:
                    ts = instante(linha.get('ultimaLeitura'))
                    if ts <= 0 or ts > agora + 5:
                        continue
                    if linha is candidato and isinstance(antigo, dict):
                        try:
                            if instante(antigo.get('ultimaLeitura')) > ts:
                                continue
                        except ValueError:
                            pass
                except (ValueError, TypeError):
                    continue
                saida[alvo] = {k: linha[k] for k in CAMPOS if k in linha}
                # O contrato central não tem o estado operacional local de pausa.
                if saida[alvo]['estado'] == 'AGUARDANDO_INTERVENCAO_HUMANA':
                    saida[alvo]['estado'] = 'INDEFINIDO'
                break
    return saida


def docker_json(container, caminho):
    resultado = subprocess.run(['docker', 'exec', container, 'cat', caminho],
                               capture_output=True, timeout=8, check=True)
    if len(resultado.stdout) > 100000:
        raise ValueError('Espelho excede limite')
    dado = json.loads(resultado.stdout)
    if not isinstance(dado, dict):
        raise ValueError('Espelho inválido')
    return dado


def executar():
    with open('/run/rpa-sessoes-espelhar.lock', 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return
        # Só instalar após o principal abandonar a escrita no destino compartilhado.
        subprocess.run(['docker', 'exec', 'oficialdata-rpa-1', 'test', '-f',
                        '/estado/infra-sessoes/espelho-central-adotado'], check=True, timeout=8)
        try:
            anterior = docker_json('oficialdata-rpa-1', DESTINO)
        except subprocess.CalledProcessError:
            anterior = {}
        leituras, falhas = {}, []
        for container, _ in PRODUTORES:
            try:
                leituras[container] = docker_json(container, '/estado/govbr-manter/status.json')
            except (subprocess.SubprocessError, ValueError):
                falhas.append(container)
        saida = combinar(anterior, leituras, datetime.datetime.now(datetime.timezone.utc).timestamp())
        # Mesmo volume/contrato que o Laravel já lê; rename atômico, sem segredo nem token.
        gravar = """const fs=require('fs');const p=process.argv[1];
const data=fs.readFileSync(0,'utf8');JSON.parse(data);
fs.writeFileSync(p+'.espelho.tmp',data,{mode:0o640});fs.renameSync(p+'.espelho.tmp',p);"""
        subprocess.run(['docker', 'exec', '-i', '-u', 'www-data', 'oficialdata-rpa-1',
                        'node', '-e', gravar, DESTINO], input=json.dumps(saida).encode(),
                       check=True, timeout=8)
        print(json.dumps({'alvos': list(saida), 'falhas_transporte': falhas}))


if __name__ == '__main__':
    try:
        executar()
    except (subprocess.SubprocessError, ValueError, OSError):
        print('Falha no transporte de medições; nenhum horário de leitura foi renovado.', file=sys.stderr)
        sys.exit(1)
