<?php

namespace App\Services\Relatorios\Conhecer;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\LeitorResultados;
use Illuminate\Support\Str;

/**
 * A resposta do Conhecer, por REGRA: Melhor Parar, Confira Antes, Falta Resposta ou Nada Contra.
 * Só `negativa` e `positiva` contam como resposta; qualquer outra situação, mesmo desconhecida,
 * é fonte que não fechou e nunca vira Nada Contra.
 */
class RespostaConhecer
{
    /** Consultadas pelo próprio documento. Listas por nome, PEP e certidões do TCU ficam de fora. */
    private const CONFIRMAM = ['ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'ceaf', 'tcu_cni_inidoneo',
        'tcu_cni_inabilitado', 'sit_trabalho_escravo'];

    private const POR_NOME = ['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks', 'ue_sancoes', 'uk_sancoes'];

    /** Respondem com conteúdo que não é achado: crédito, renda, cadastro do bureau e vínculos. */
    private const INFORMATIVAS = ['credito_score_pf', 'credito_score_pj', 'renda_presumida', 'cadastro_quod', 'participacao_societaria'];

    private const TONS = ['parar' => 'restricao', 'conferir' => 'alerta', 'falta' => 'neutro'];

    public static function confirmado(string $chave, array $bloco): bool
    {
        return in_array($chave, self::CONFIRMAM, true) && empty($bloco['requer_revisao_manual']);
    }

    /**
     * @param  list<array{chave: string, rotulo: string, grupo: string, situacao: string, confirmado: bool}>  $itens
     * @param  array{situacao_irregular: bool, falecido: bool, razao: string, cadeia_completa: ?bool, achados_socios: int, socios_sem_busca: bool, processo_falencia: bool}  $contexto
     * @return array{codigo: string, rotulo: string, motivos: list<array{chave: string, tom: string, texto: string}>, semaforo: string}
     */
    public function avaliar(array $itens, array $contexto): array
    {
        $motivos = $this->doContexto($contexto);
        $cadastroNoContexto = $contexto['situacao_irregular'] || $contexto['falecido'];

        foreach ($itens as $item) {
            $motivo = $this->doItem($item);
            if ($motivo !== null && ! ($cadastroNoContexto && str_starts_with($item['chave'], 'cadastro') && $motivo[0] === 'conferir')) {
                $motivos[] = $motivo;
            }
        }
        if ($itens === []) {
            $motivos[] = ['falta', 30, 'fontes', 'Nenhuma fonte foi consultada'];
        }

        // Ordenação estável: no empate vale a ordem de chegada.
        usort($motivos, fn (array $a, array $b) => $a[1] <=> $b[1]);

        $niveis = array_column($motivos, 0);
        $codigo = match (true) {
            in_array('parar', $niveis, true) => 'parar',
            in_array('conferir', $niveis, true) => 'conferir',
            $niveis !== [] => 'falta',
            default => 'nada',
        };

        return [
            'codigo' => $codigo,
            'rotulo' => ['parar' => 'Melhor Parar', 'conferir' => 'Confira Antes', 'falta' => 'Falta Resposta', 'nada' => 'Nada Contra'][$codigo],
            'motivos' => array_map(fn (array $m) => ['chave' => $m[2], 'tom' => self::TONS[$m[0]], 'texto' => $m[3]], $motivos),
            'semaforo' => match ($codigo) {
                'parar' => RelatorioPedido::SEMAFORO_VERMELHO,
                'nada' => RelatorioPedido::SEMAFORO_VERDE,
                default => RelatorioPedido::SEMAFORO_AMARELO,
            },
        ];
    }

    /** @return list<array{string, int, string, string}> nível, gravidade (menor é pior), chave, texto */
    private function doContexto(array $contexto): array
    {
        $razao = Str::upper(Str::ascii($contexto['razao']));
        $socios = $contexto['achados_socios'];
        $motivos = [];

        if ($contexto['falecido']) {
            $motivos[] = ['parar', 0, 'cadastro', 'A Receita registra o óbito'];
        }
        if ($contexto['situacao_irregular']) {
            $motivos[] = ['parar', 1, 'cadastro', 'O cadastro na Receita não está regular'];
        }
        if (preg_match('/\bFALIDA\b/', $razao) === 1) {
            $motivos[] = ['parar', 2, 'razao', 'O nome da empresa indica falência'];
        }
        if ($contexto['processo_falencia']) {
            $motivos[] = ['conferir', 12, 'falencia', 'Há processo de falência ou recuperação judicial'];
        }
        if (preg_match('/\bRECUPERACAO\s+JUDICIAL\b/', $razao) === 1) {
            $motivos[] = ['conferir', 12, 'razao', 'O nome da empresa indica recuperação judicial'];
        }
        if ($socios > 0) {
            $motivos[] = ['conferir', 17, 'socios', $socios === 1
                ? 'Há 1 achado em sócio ou administrador'
                : "Há {$socios} achados em sócios ou administradores"];
        }
        if ($contexto['cadeia_completa'] === false) {
            $motivos[] = ['conferir', 19, 'cadeia', 'Não foi possível seguir todos os sócios até as pessoas'];
        }
        if ($contexto['socios_sem_busca']) {
            $motivos[] = ['falta', 30, 'socios', 'Nem todos os sócios foram procurados nas listas'];
        }

        return $motivos;
    }

    /** @return array{string, int, string, string}|null */
    private function doItem(array $item): ?array
    {
        $chave = $item['chave'];
        $grupo = $item['grupo'];
        $nome = str_replace([' — ', ' · ', '—'], ', ', $item['rotulo']);

        $semResposta = match ($item['situacao']) {
            LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA => null,
            LeitorResultados::NAO_RESPONDEU => "{$nome} não respondeu",
            LeitorResultados::NAO_CONSULTADA => "{$nome} não foi consultada",
            default => "{$nome} não deu resposta conclusiva",
        };
        if ($semResposta !== null) {
            return ['falta', 30, $chave, $semResposta];
        }
        if ($item['situacao'] === LeitorResultados::NEGATIVA || $grupo === 'privada' || in_array($chave, self::INFORMATIVAS, true)) {
            return null;
        }
        if ($item['confirmado'] && in_array($chave, self::CONFIRMAM, true)) {
            return $chave === 'sit_trabalho_escravo'
                ? ['parar', 3, $chave, 'Consta na lista de trabalho escravo']
                : ['parar', 4, $chave, "Consta em {$nome}"];
        }

        [$gravidade, $texto] = match (true) {
            in_array($chave, self::POR_NOME, true) => [10, "Nome parecido em {$nome}, falta confirmar se é o mesmo"],
            $chave === 'tcu_contas_irregulares' => [11, 'Há registro de contas irregulares no TCU'],
            $chave === 'tcu_cnp' => [15, 'Há processo no TCU'],
            $grupo === 'sancao' => [10, "Há um registro em {$nome} que precisa ser conferido"],
            $grupo === 'politico' => [18, 'Exerce ou exerceu cargo público'],
            $grupo === 'divida' => [13, "Há dívida registrada em {$nome}"],
            $grupo === 'trabalhista' => [14, "Há registro trabalhista em {$nome}"],
            $grupo === 'processos', $grupo === 'judicial_federal', str_starts_with($grupo, 'tj_') => [15, "Há processo em {$nome}"],
            default => [16, "{$nome} trouxe um registro para conferir"],
        };

        return ['conferir', $gravidade, $chave, $texto];
    }
}
