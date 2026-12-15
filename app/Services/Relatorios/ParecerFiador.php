<?php

namespace App\Services\Relatorios;

use App\Models\Processo;
use App\Models\RelatorioPedido;
use App\Services\Cartorio\LeituraMatricula;

/**
 * Parecer do fiador do R4 (docs/produtos/relatorios/r4-inquilino.md, seção "Fiador"). Regra pura,
 * nunca IA: o imóvel dele serve de garantia (dono atual, ônus, alertas da leitura) e a pessoa dele
 * passa pela mesma régua do inquilino ({@see ParecerLocacao} com papel `fiador`).
 *
 * Fatos (`$f`): estado (de {@see ExecutarFiadorLocacao}), nome, leitura_status, conferencia (de
 * {@see ConferenciaVendedor} com o fiador como único "vendedor"), onus_vigentes, alertas_leitura,
 * pessoa (saída do `ParecerLocacao`, ou null quando a pessoa não chegou a tempo). Desde 14/12/2026:
 * outorga (`{situacao: exigida|dispensada|null, conjuge_nome, conjuge_documento}`, só fiador PF, de
 * {@see PessoasDaMatricula::outorgaConjugal()}), proprietarios (da leitura, pela fração), achados
 * (`[{nome, papel, cor}]`: cônjuge e outros donos consultados, cor do R1) e processos_onus.
 */
class ParecerFiador
{
    /** Ônus que tiram o imóvel da garantia. Cláusula de impenhorabilidade: o credor não penhora. */
    public const ONUS_VERMELHO = [...SemaforoImovel::ONUS_VERMELHO, 'impenhorabilidade'];

    /**
     * Linha fixa do PDF para fiador PF: a outorga do cônjuge (CC art. 1.647, III; Súmula 332 do STJ)
     * vale mesmo quando o cônjuge não é dono, e a base não diz o estado civil. Não muda a cor.
     */
    public const AVISO_CONJUGE = 'Fiador casado: a fiança só vale com a autorização do cônjuge, salvo no regime de separação absoluta de bens (Código Civil, art. 1.647, III).';

    /** @return array{cor: string, rotulo: string, gatilhos: list<array{cor: string, texto: string}>} */
    public function avaliar(array $f): array
    {
        $vermelho = [];
        $amarelo = [];
        $estado = (string) ($f['estado'] ?? '');

        if ($estado === ExecutarFiadorLocacao::ESTADO_SEM_MATRICULA) {
            $amarelo[] = 'O cartório não entregou a matrícula do imóvel do fiador; o valor dela foi devolvido.';
        } elseif ($estado !== ExecutarFiadorLocacao::ESTADO_PRONTO) {
            $amarelo[] = ! empty($f['ficha'])
                ? 'A matrícula do imóvel do fiador ainda não chegou: nossa equipe confere com o cartório e responde pelo e-mail do seu pedido.'
                : 'A matrícula do imóvel do fiador ainda não chegou: se o cartório entregar, ela fica disponível no pedido; se não, o valor dela volta ao seu saldo.';
        } elseif (($f['leitura_status'] ?? null) !== LeituraMatricula::STATUS_CONCLUIDA) {
            $amarelo[] = 'Não conseguimos ler a matrícula com segurança; confira o PDF anexo.';
        } else {
            $this->imovel($f, $vermelho, $amarelo);
        }

        $pessoa = (array) ($f['pessoa'] ?? []);
        foreach ((array) ($pessoa['gatilhos'] ?? []) as $g) {
            if (($g['cor'] ?? null) === RelatorioPedido::SEMAFORO_VERMELHO) {
                $vermelho[] = 'Fiador: '.$g['texto'];
            } elseif (($g['cor'] ?? null) === RelatorioPedido::SEMAFORO_AMARELO) {
                $amarelo[] = 'Fiador: '.$g['texto'];
            }
        }

        $cor = $vermelho !== [] ? RelatorioPedido::SEMAFORO_VERMELHO
            : ($amarelo !== [] ? RelatorioPedido::SEMAFORO_AMARELO : RelatorioPedido::SEMAFORO_VERDE);

        return [
            'cor' => $cor,
            'rotulo' => self::rotulo($cor),
            'gatilhos' => array_merge(
                array_map(fn ($t) => ['cor' => RelatorioPedido::SEMAFORO_VERMELHO, 'texto' => $t], $vermelho),
                array_map(fn ($t) => ['cor' => RelatorioPedido::SEMAFORO_AMARELO, 'texto' => $t], $amarelo),
            ),
        ];
    }

    public static function rotulo(?string $cor): string
    {
        return match ($cor) {
            RelatorioPedido::SEMAFORO_VERMELHO => 'Fiador não serve como garantia',
            RelatorioPedido::SEMAFORO_AMARELO => 'Fiador com ressalvas',
            RelatorioPedido::SEMAFORO_VERDE => 'Fiador confirmado',
            default => '-',
        };
    }

    private function imovel(array $f, array &$vermelho, array &$amarelo): void
    {
        $nome = (string) ($f['nome'] ?? '');
        $fiador = (array) (data_get($f, 'conferencia.vendedores', [])[0] ?? []);
        if (($fiador['resultado'] ?? null) === ConferenciaVendedor::NAO_CONFERE) {
            $vermelho[] = 'O fiador '.($nome !== '' ? $nome.' ' : '').'não consta como dono atual na matrícula.';
        } elseif (($fiador['resultado'] ?? null) === ConferenciaVendedor::NAO_VERIFICAVEL) {
            $amarelo[] = 'Não foi possível conferir o fiador com a matrícula; confira o PDF anexo.';
        }
        // Fiança sem a assinatura do cônjuge não vale nada (CC art. 1.647, III; Súmula 332 do STJ).
        $outorga = (array) ($f['outorga'] ?? []);
        $conjugeNome = trim((string) ($outorga['conjuge_nome'] ?? ''));
        if (($outorga['situacao'] ?? null) === 'exigida') {
            $amarelo[] = 'O fiador é casado'.($conjugeNome !== '' ? ' com '.$conjugeNome : '').': o cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ).';
        }
        $ehConjuge = fn (array $dono) => ($outorga['situacao'] ?? null) === 'exigida' && (
            (($outorga['conjuge_documento'] ?? null) !== null && ($dono['documento'] ?? null) === $outorga['conjuge_documento'])
            || ($conjugeNome !== '' && ConferenciaVendedor::normalizarNome((string) ($dono['nome'] ?? '')) === ConferenciaVendedor::normalizarNome($conjugeNome)));
        // Outro dono não assina a fiança (é garantia pessoal do fiador): só a parte do fiador responde.
        foreach ((array) data_get($f, 'conferencia.nao_informados', []) as $dono) {
            if ($ehConjuge((array) $dono)) {
                continue;
            }
            $fracao = $this->fracaoDe((array) $dono, (array) ($f['proprietarios'] ?? []));
            $amarelo[] = (($dono['nome'] ?? '') ?: 'Outra pessoa').' também é dono do imóvel'.($fracao !== null ? ' ('.$fracao.')' : '').': só a parte do fiador responde pela dívida.';
        }

        // Processo do ônus lido pelo número: arquivado não tira a cor (a constrição segue até a baixa).
        $arquivados = [];
        foreach ((array) ($f['processos_onus'] ?? []) as $p) {
            if (($p['situacao'] ?? null) === 'arquivado' && ($p['consultado'] ?? false) === true) {
                $arquivados[(string) ($p['numero'] ?? '')] = true;
            }
        }

        foreach ((array) ($f['onus_vigentes'] ?? []) as $o) {
            $tipo = (string) ($o['tipo'] ?? '');
            $rotulo = (LeituraMatricula::TIPOS_ONUS[$tipo] ?? $tipo).' em vigor ('.($o['ato'] ?? '-').')';
            $numero = preg_replace('/\D/', '', (string) ($o['processo'] ?? '')) ?? '';
            if ($tipo === 'penhora' && $numero !== '' && isset($arquivados[$numero])) {
                $vermelho[] = 'O processo '.(Processo::formatarNumero($numero) ?? $numero).' terminou, mas a penhora continua registrada na matrícula: o imóvel só serve de garantia depois da baixa no cartório.';
            } elseif (in_array($tipo, self::ONUS_VERMELHO, true)) {
                $vermelho[] = $rotulo.': o imóvel não serve de garantia como está.';
            } elseif ($tipo === 'usufruto') {
                $amarelo[] = $rotulo.': outra pessoa tem o direito de usar o imóvel.';
            } elseif (in_array($tipo, SemaforoImovel::ONUS_AMARELO, true)) {
                $amarelo[] = $rotulo.': o imóvel já garante outra dívida.';
            } else {
                // Ação averbada, servidão, cláusulas e o que a leitura não tipou: nunca "sem ônus".
                $amarelo[] = $rotulo.': confira o impacto na garantia.';
            }
        }

        foreach ((array) ($f['alertas_leitura'] ?? []) as $al) {
            match ($al['codigo'] ?? null) {
                'venda_apos_constricao', 'titular_falecido' => $vermelho[] = (string) $al['texto'],
                'consolidacao_fiduciaria' => $amarelo[] = (string) $al['texto'],
                default => null,
            };
        }

        // Quem a matrícula mostrou e foi consultado: ressalva, nunca vermelho (o fiador em si segue bom).
        foreach ((array) ($f['achados'] ?? []) as $a) {
            $cor = (string) ($a['cor'] ?? '');
            if (! in_array($cor, [RelatorioPedido::SEMAFORO_VERMELHO, RelatorioPedido::SEMAFORO_AMARELO], true)) {
                continue;
            }
            $grau = $cor === RelatorioPedido::SEMAFORO_VERMELHO ? 'alto risco' : 'pontos de atenção';
            $amarelo[] = ($a['papel'] ?? '') === 'conjuge'
                ? 'Cônjuge do fiador '.$a['nome'].': '.$grau.' nas certidões e processos; dívidas dele podem alcançar o imóvel.'
                : 'Outro dono '.$a['nome'].': '.$grau.' nas certidões e processos; a parte dele pode ser penhorada e o imóvel ir a leilão inteiro.';
        }
    }

    /** A fração do outro dono na leitura (por CPF/CNPJ, ou pelo nome quando a conferência não tem documento). */
    private function fracaoDe(array $dono, array $proprietarios): ?string
    {
        foreach ($proprietarios as $p) {
            $mesmo = (($dono['documento'] ?? null) !== null && ($p['documento'] ?? null) === $dono['documento'])
                || ConferenciaVendedor::normalizarNome((string) ($p['nome'] ?? '')) === ConferenciaVendedor::normalizarNome((string) ($dono['nome'] ?? ''));
            if ($mesmo) {
                return filled($p['fracao'] ?? null) ? (string) $p['fracao'] : null;
            }
        }

        return null;
    }
}
