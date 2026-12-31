<?php

namespace App\Services\Relatorios\Conhecer;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\LeitorResultados;
use Illuminate\Support\Str;

/**
 * A resposta do Conhecer, por REGRA: Restrição Encontrada, Pontos de Atenção, Falta Resposta ou Nada Contra.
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
    private const INFORMATIVAS = ['credito_score_pf', 'credito_score_pj', 'renda_presumida', 'cadastro_quod', 'participacao_societaria', 'serasa', 'quod_restritivo_acoes'];

    /** Até aqui cada tribunal é um motivo; acima disso, são contados num motivo só. */
    private const TRIBUNAIS_SOLTOS = 2;

    private const TONS = ['parar' => 'restricao', 'conferir' => 'alerta', 'falta' => 'neutro'];

    /** Os itens que repetem o fato do cadastro, que o contexto já traz. */
    private const ITENS_DO_CADASTRO = ['cadastro', 'cadastro_pf'];

    public static function confirmado(string $chave, array $bloco): bool
    {
        return in_array($chave, self::CONFIRMAM, true) && empty($bloco['requer_revisao_manual']);
    }

    /**
     * O texto do cadastro como código. PJ: descrição ou código da Receita. PF: texto da Receita ou
     * letra do bureau. Vazio ou desconhecido é `sem_resposta`, nunca `regular`.
     *
     * @return 'regular'|'pendente'|'irregular'|'nao_encontrado'|'sem_resposta'
     */
    public static function cadastro(string $tipoPessoa, ?string $situacao, bool $encontrado = true): string
    {
        $texto = rtrim(Str::upper(Str::squish(Str::ascii((string) $situacao))), ' .');

        if (! $encontrado || $texto === 'NAO_ENCONTRADO') {
            return 'nao_encontrado';
        }

        return match ($tipoPessoa) {
            'PJ' => match (ltrim($texto, '0')) {
                'ATIVA', '2' => 'regular',
                'SUSPENSA', 'INAPTA', 'BAIXADA', 'NULA', '1', '3', '4', '8' => 'irregular',
                default => 'sem_resposta',
            },
            'PF' => match (true) {
                in_array($texto, ['REGULAR', 'R'], true) => 'regular',
                in_array($texto, ['PENDENTE DE REGULARIZACAO', 'P'], true) => 'pendente',
                str_starts_with($texto, 'CANCELAD'),
                in_array($texto, ['SUSPENSA', 'SUSPENSO', 'NULA', 'NULO', 'IRREGULAR', 'TITULAR FALECIDO', 'S', 'C', 'N', 'T'], true) => 'irregular',
                default => 'sem_resposta',
            },
            default => 'sem_resposta',
        };
    }

    /**
     * `cadastro` aceita também `nao_confirmado`: a Receita recusou o CPF com a data que foi usada.
     * Dívida listada no crédito pede conferência quando nada mais pede; nunca manda parar.
     *
     * @param  list<array{chave: string, rotulo: string, grupo: string, situacao: string, confirmado: bool}>  $itens
     * @param  array{cadastro: string, falecido: bool, razao: string, cadeia_completa: ?bool, achados_socios: int, socios_sem_busca: bool, processo_falencia: bool, credito_com_registros?: bool}  $contexto
     *                                                                                                                                                                                                        O motivo que junta tribunais traz as fontes dele em `fontes`.
     * @return array{codigo: string, rotulo: string, motivos: list<array{chave: string, tom: string, texto: string, fontes?: list<string>}>, semaforo: string}
     */
    public function avaliar(array $itens, array $contexto): array
    {
        $motivos = $this->doContexto($contexto);
        $cadastroNoContexto = $contexto['falecido'] || $contexto['cadastro'] !== 'regular';

        foreach ($itens as $item) {
            if ($cadastroNoContexto && in_array($item['chave'], self::ITENS_DO_CADASTRO, true)) {
                continue;
            }
            $motivo = $this->doItem($item);
            if ($motivo !== null) {
                $motivos[] = $motivo;
            }
        }
        $motivos = $this->juntarTribunais($motivos, $itens);
        if ($itens === []) {
            $motivos[] = ['falta', 30, 'fontes', 'Nenhuma fonte foi consultada'];
        }

        if (array_diff(array_column($motivos, 0), ['falta']) === [] && ($contexto['credito_com_registros'] ?? false)) {
            $motivos[] = ['conferir', 13, 'credito', 'O crédito traz registros de dívida'];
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
            'rotulo' => ['parar' => 'Restrição Encontrada', 'conferir' => 'Pontos de Atenção', 'falta' => 'Falta Resposta', 'nada' => 'Nada Contra'][$codigo],
            'motivos' => array_map(fn (array $m) => ['chave' => $m[2], 'tom' => self::TONS[$m[0]], 'texto' => $m[3]] + (isset($m[4]) ? ['fontes' => $m[4]] : []), $motivos),
            'semaforo' => match ($codigo) {
                'parar' => RelatorioPedido::SEMAFORO_VERMELHO,
                'nada' => RelatorioPedido::SEMAFORO_VERDE,
                default => RelatorioPedido::SEMAFORO_AMARELO,
            },
        ];
    }

    /** Dezenas de tribunais viram dois motivos: os que têm processo e os que não responderam. */
    private function juntarTribunais(array $motivos, array $itens): array
    {
        $deTribunal = array_column(array_filter($itens, fn (array $i) => $i['grupo'] === 'processos'), 'chave');
        foreach (['conferir' => ['processos', 'Há processo em %d tribunais'], 'falta' => ['tribunais', '%d tribunais não responderam por completo']] as $nivel => [$chave, $texto]) {
            $dele = array_filter($motivos, fn (array $m) => $m[0] === $nivel && in_array($m[2], $deTribunal, true));
            $fontes = array_values(array_column($dele, 2));
            $n = count(array_unique(array_map(fn (string $f) => ComposicaoConhecer::tribunal($f) ?? $f, $fontes)));
            if ($n > self::TRIBUNAIS_SOLTOS) {
                $motivos = array_values(array_diff_key($motivos, $dele));
                $motivos[] = [$nivel, $nivel === 'falta' ? 30 : 15, $chave, sprintf($texto, $n), $fontes];
            }
        }

        return $motivos;
    }

    /** @return list<array{string, int, string, string}> nível, gravidade (menor é pior), chave, texto */
    private function doContexto(array $contexto): array
    {
        $razao = Str::upper(Str::ascii($contexto['razao']));
        $socios = $contexto['achados_socios'];
        $motivos = [];

        // Um fato, um motivo: o óbito já diz o que há de pior no cadastro.
        $cadastro = $contexto['falecido']
            ? ['parar', 0, 'cadastro', 'A Receita registra o óbito']
            : match ($contexto['cadastro']) {
                'regular' => null,
                'irregular' => ['parar', 1, 'cadastro', 'O cadastro na Receita não está regular'],
                'pendente' => ['conferir', 9, 'cadastro', 'O CPF está pendente de regularização na Receita'],
                'nao_confirmado' => ['conferir', 9, 'cadastro', 'A Receita não confirmou este CPF com a data de nascimento informada'],
                'nao_encontrado' => ['conferir', 9, 'cadastro', 'A Receita não encontrou este cadastro'],
                default => ['falta', 30, 'cadastro', 'A Receita não informou a situação do cadastro'],
            };
        if ($cadastro !== null) {
            $motivos[] = $cadastro;
        }
        if (preg_match('/\bFALIDA\b/', $razao) === 1) {
            $motivos[] = ['parar', 2, 'razao', 'O nome da empresa indica falência'];
        }
        if ($contexto['processo_falencia']) {
            $motivos[] = ['conferir', 12, 'falencia', 'Há processo de falência ou recuperação judicial'];
        }
        if (! $contexto['processo_falencia'] && preg_match('/\bRECUPERACAO\s+JUDICIAL\b/', $razao) === 1) {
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
            $chave === 'protestos' => [13, 'Há protesto registrado em cartório'],
            in_array($chave, self::POR_NOME, true) => [10, "Nome parecido em {$nome}, falta confirmar se é o mesmo"],
            $chave === 'tcu_contas_irregulares' => [11, 'Há registro de contas irregulares no TCU'],
            $chave === 'tcu_cnp' => [15, 'Há processo no TCU'],
            $grupo === 'sancao' => [10, "Há um registro em {$nome} que precisa ser conferido"],
            $grupo === 'politico' => [18, 'Consta na lista de cargos públicos, falta confirmar'],
            $grupo === 'divida' => [13, "Há dívida registrada em {$nome}"],
            $grupo === 'trabalhista' => [14, "Há registro trabalhista em {$nome}"],
            $grupo === 'processos', $grupo === 'judicial_federal', str_starts_with($grupo, 'tj_') => [15, "Há processo em {$nome}"],
            default => [16, "{$nome} trouxe um registro para conferir"],
        };

        return ['conferir', $gravidade, $chave, $texto];
    }
}
