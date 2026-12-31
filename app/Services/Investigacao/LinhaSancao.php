<?php

namespace App\Services\Investigacao;

use App\Support\Pdf\TextoComprovante;
use App\Support\TextoOficial;
use App\Support\Uf;
use Illuminate\Support\Carbon;

/**
 * Como cada registro de Integridade aparece na lista: ícone, duas colunas de apoio e a barra. O
 * formato segue o que a fonte publica: sanção com prazo, multa, acordo, processo, convênio ou nome
 * parecido. Quem lê o registro é o `SancaoEstudio`.
 */
final class LinhaSancao
{
    private const POR_NOME = ['ofac_sancoes', 'onu_sancoes', 'ue_sancoes', 'uk_sancoes', 'icij_offshore_leaks', 'pep_cgu'];

    /** Chave => [explicação da fonte, as três colunas]. */
    private const FONTES = [
        'ceis' => ['Cadastro de Empresas Inidôneas e Suspensas', ['Órgão', 'Sanção', 'Vale Até']],
        'cnep' => ['Cadastro Nacional de Empresas Punidas, Lei Anticorrupção', ['Órgão', 'Sanção', 'Multa']],
        'cepim' => ['Entidades sem Fins Lucrativos Impedidas', ['Órgão', 'Motivo', 'Convênio']],
        'leniencia' => ['Acordos da Lei Anticorrupção', ['Órgão', 'Situação', 'Prazo do Acordo']],
        'ceaf' => ['Servidores Expulsos do Governo Federal', ['Órgão', 'Penalidade', 'Data']],
        'improbidade' => ['Condenações no Conselho Nacional de Justiça', ['Processo', 'Nome no Processo', 'Documento']],
        'sit_trabalho_escravo' => ['Cadastro de Empregadores, Ministério do Trabalho', ['Estabelecimento', 'Trabalhadores', 'Na Lista Desde']],
        'ibama_autuacoes' => ['Multas ambientais aplicadas', ['Auto', 'Situação do Débito', 'Valor']],
        'tcu_contas_irregulares' => ['Contas julgadas pelo TCU', ['Acórdão', 'Processo', 'Decisão Final']],
        'tcu_contas_irregulares_eleitoral' => ['Contas julgadas pelo TCU, efeito eleitoral', ['Acórdão', 'Processo', 'Decisão Final']],
        'ofac_sancoes' => ['Sanções dos Estados Unidos', ['Nome na Lista', 'Programa', 'Semelhança']],
        'onu_sancoes' => ['Sanções das Nações Unidas', ['Nome na Lista', 'Lista', 'Semelhança']],
        'ue_sancoes' => ['Sanções da União Europeia', ['Nome na Lista', 'Programa', 'Semelhança']],
        'uk_sancoes' => ['Sanções do Reino Unido', ['Nome na Lista', 'Programa', 'Semelhança']],
        'icij_offshore_leaks' => ['Vazamentos publicados pelo ICIJ', ['Nome na Lista', 'País', 'Semelhança']],
        'pep_cgu' => ['Pessoas Expostas Politicamente', ['Órgão', 'Função', 'Semelhança']],
    ];

    private const CLASSES = [
        'inidoneidade' => ['Inidoneidade', 'proibido', 'at'],
        'impedimento' => ['Impedimento', 'cadeado', ''],
        'suspensao' => ['Suspensão', 'pausa', ''],
    ];

    /**
     * @param  callable(string): ?string  $texto  o campo já formatado
     * @param  array  $r  o registro cru
     * @param  array  $lido  o que o `SancaoEstudio` já leu dele
     */
    public static function registro(string $chave, array $r, array $lido, callable $texto): array
    {
        $prazo = fn (?string $inicio, ?string $fim) => self::prazo($inicio, $fim);
        $linha = ['nome' => $lido['titulo'], 'apoio' => implode(', ', array_filter([$texto('municipio'), Uf::nome($texto('uf') ?? $texto('estado'))])),
            'classe' => null, 'junta' => null, 'icone' => 'registro', 'tom' => '', 'meio' => [$lido['tipo'], ''], 'fim' => [$lido['data'] ?? '', ''], 'parte' => null];
        $encerrada = ($lido['selo'][1] ?? null) === 'Encerrada';

        if ($chave === 'ceis') {
            $classe = self::classe($lido['tipo']);
            [$rotulo, $icone, $tom] = self::CLASSES[$classe] ?? [$lido['tipo'], 'registro', ''];
            $linha = ['classe' => $classe, 'icone' => $icone, 'tom' => $tom, 'meio' => [$rotulo, self::alcance($classe, (string) ($r['fundamentacao_legal'] ?? ''))]] + $linha;
        }
        if ($chave === 'cnep') {
            $multa = TextoComprovante::centavos($r['valor_multa'] ?? null) ?: null;
            $linha = ['icone' => 'dinheiro', 'centavos' => $multa, 'meio' => [preg_match('/publica/iu', $lido['tipo']) ? 'Publicação da Decisão' : $lido['tipo'], ''],
                'fim' => $multa ? [$texto('valor_multa'), ''] : [$lido['periodo'], '']] + $linha;
        }
        if (in_array($chave, ['ceis', 'cnep'], true)) {
            $processo = preg_replace('/\W/u', '', (string) ($r['processo'] ?? ''));
            // O mesmo ato chega repetido, com o órgão escrito de outro jeito. Só junta com processo e período iguais.
            $linha['junta'] = $processo === '' ? null : implode('|', [$processo, TextoComprovante::ordemData($r['data_inicio'] ?? null),
                TextoComprovante::ordemData($r['data_termino'] ?? null), $chave === 'ceis' ? $linha['classe'] : '']);
        }
        if (in_array($chave, SancaoEstudio::COM_VIGENCIA, true) && ! in_array($chave, ['cnep', 'ceaf'], true)) {
            $linha = array_merge($linha, $prazo($texto('data_inicio') ?? $texto('inicio'), $texto('data_termino') ?? $texto('fim')));
            if ($chave !== 'ceis') {
                [$linha['icone'], $linha['tom']] = ['proibido', 'at'];
            }
        }
        if ($chave === 'leniencia') {
            $empresas = count(array_filter(array_map('trim', explode(';', (string) $texto('empresas')))));
            $linha = array_merge($linha, ['icone' => 'acordo', 'apoio' => $empresas ? self::contar($empresas, 'empresa no acordo', 'empresas no acordo') : '',
                'meio' => [$texto('situacao') ?? 'Acordo de Leniência', $lido['data'] ? 'Desde '.$lido['data'] : '']]);
            if ($fim = $texto('data_termino') ?? $texto('fim')) {
                $linha = array_merge($linha, $prazo($texto('data_inicio') ?? $texto('inicio'), $fim));
                if ($linha['fim'][1] === 'Encerrada') {
                    [$linha['fim'][1], $linha['tom']] = ['Prazo Vencido', 'fora'];
                }
            }
        }
        $linha = match (true) {
            $chave === 'cepim' => array_merge($linha, ['icone' => 'folha', 'meio' => [$lido['tipo'], ''], 'fim' => [$texto('convenio') ?? '', '']]),
            $chave === 'improbidade' => array_merge($linha, ['icone' => 'martelo', 'tom' => 'at', 'nome' => preg_replace('/^Processo /u', '', $lido['titulo']),
                'meio' => [$texto('nome') ?? '', ''], 'fim' => [$texto('cpf_cnpj') ?? '', '']]),
            $chave === 'sit_trabalho_escravo' => array_merge($linha, ['icone' => 'atencao', 'tom' => 'at',
                'nome' => TextoOficial::nomeEntidade($r['estabelecimento'] ?? null) ?? $lido['titulo'],
                'meio' => [($n = (int) ($r['trabalhadores_envolvidos'] ?? 0)) ? self::contar($n, 'Trabalhador', 'Trabalhadores') : '', ($ano = $texto('ano_acao')) ? 'Ação de '.$ano : ''],
                'fim' => [$texto('inclusao_data') ?? '', '']]),
            $chave === 'ibama_autuacoes' => array_merge($linha, ['icone' => 'dinheiro', 'apoio' => implode(', ', array_filter([$linha['apoio'], $lido['data']])),
                'meio' => [$texto('status_debito') ?? '', ''], 'fim' => [$texto('valor_multa') ?? '', '']]),
            str_starts_with($chave, 'tcu_contas') => array_merge($linha, ['icone' => 'martelo', 'tom' => 'at', 'nome' => preg_replace('/^Acórdão /u', '', $lido['titulo']),
                'meio' => [$texto('processo') ?? '', ''], 'fim' => [$texto('data_transito_julgado') ?? '', '']]),
            in_array($chave, self::POR_NOME, true) => array_merge($linha, self::porNome($chave, $r, $texto)),
            default => $linha,
        };
        // A base federal abrevia o nome do Ibama, e a sigla do estado chega em minúscula depois da barra.
        $linha['nome'] = preg_match('/^inst\W*bras\W.*meio amb/iu', $linha['nome']) ? 'Ibama'
            : preg_replace_callback('#/([a-z]{2})$#u', fn ($m) => '/'.strtoupper($m[1]), $linha['nome']);
        if ($encerrada) {
            $linha['tom'] = 'fora';
        }

        return $linha;
    }

    public static function base(array $lida): array
    {
        [$icone, $tom] = match ($lida['selo'][0]) {
            'ok' => ['feito', 'ok'], 'at' => ['proibido', 'at'], default => ['clock', 'fora'],
        };

        return ['nome' => $lida['titulo'], 'apoio' => '', 'classe' => null, 'junta' => null, 'icone' => $icone, 'tom' => $tom,
            'meio' => [$lida['selo'][1], ''], 'fim' => [$lida['tipo'], ''], 'parte' => null];
    }

    /** O que vale para a fonte inteira: a explicação, as colunas, o selo e a conclusão. */
    public static function fonte(string $chave, array $registros, int $total, bool $consolidada): array
    {
        $unicos = self::unicos($registros);
        // Sanção sem prazo também vale hoje.
        $vigentes = count(array_filter($unicos, fn ($r) => ($r['selo'][1] ?? null) === 'Vigente' || $r['linha']['fim'][0] === 'Sem Prazo'));
        $n = max($total, count($registros)) === count($registros) ? count($unicos) : $total;
        [$descricao, $colunas] = self::FONTES[$chave] ?? ['', $consolidada ? ['Base', 'Resultado', 'Emissor'] : ['Registro', 'Tipo', 'Data']];
        if (in_array($chave, ['tce_sp_apenados', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado'], true)) {
            $colunas = ['Órgão', 'Sanção', 'Vale Até'];
        }
        $centavos = array_sum(array_map(fn ($r) => $r['linha']['centavos'] ?? 0, $unicos));
        $selo = match (true) {
            $consolidada && $total > 0 => ['at', $total.' de '.self::contar(count($registros), 'Base', 'Bases')],
            $consolidada && in_array('Sem Resposta', array_column(array_column($registros, 'selo'), 1), true) => ['nao', 'Incompleta'],
            $consolidada => ['ok', 'Nada Consta'],
            $centavos > 0 => ['at', 'R$ '.number_format($centavos / 100, 2, ',', '.').' em Multas'],
            $vigentes > 0 => ['at', self::contar($vigentes, 'Vigente', 'Vigentes')],
            $chave === 'leniencia' => ['achou', self::contar($n, 'Acordo', 'Acordos')],
            in_array($chave, self::POR_NOME, true) => ['at', self::contar($n, 'Nome', 'Nomes')],
            default => ['at', self::contar($n, 'Registro', 'Registros')],
        };

        return [
            'descricao' => $consolidada ? self::contar(count($registros), 'base consultada', 'bases consultadas').' em uma certidão' : $descricao,
            'colunas' => $colunas, 'selo' => $selo, 'aviso' => self::aviso($chave, $unicos),
        ];
    }

    /** Uma linha por ato. A multa fica na frente da publicação da decisão do mesmo processo. */
    private static function unicos(array $registros): array
    {
        $unicos = [];
        foreach ($registros as $i => $r) {
            $junta = $r['linha']['junta'] ?? '#'.$i;
            if (! isset($unicos[$junta]) || ($r['linha']['centavos'] ?? 0) > ($unicos[$junta]['linha']['centavos'] ?? 0)) {
                $unicos[$junta] = $r;
            }
        }

        return array_values($unicos);
    }

    /** @return array{tom: string, icone: string, forte: string, texto: string}|null */
    private static function aviso(string $chave, array $unicos): ?array
    {
        if ($chave === 'ceis') {
            $graves = array_values(array_filter($unicos, fn ($r) => $r['linha']['classe'] === 'inidoneidade' && ($r['selo'][1] ?? null) !== 'Encerrada'));
            if (! $graves) {
                return null;
            }
            $semPrazo = count(array_filter($graves, fn ($r) => $r['selo'] === null));
            $n = count($graves);
            $datas = array_filter(array_map(fn ($r) => $r['selo'] ? preg_replace('/^Até /u', '', $r['periodo']) : null, $graves));
            usort($datas, fn ($a, $b) => TextoComprovante::ordemData($b) <=> TextoComprovante::ordemData($a));

            return ['tom' => 'at', 'icone' => 'proibido', 'forte' => 'Não pode contratar com nenhum órgão público.', 'texto' => match (true) {
                $n === 1 => $semPrazo ? 'É uma inidoneidade sem prazo.' : 'É uma inidoneidade, até '.$datas[0].'.',
                $semPrazo > 0 => 'São '.$n.' inidoneidades, '.($semPrazo === 1 ? 'uma delas' : $semPrazo.' delas').' sem prazo.',
                default => 'São '.$n.' inidoneidades, a mais longa até '.$datas[0].'.',
            }];
        }

        return match (true) {
            $chave === 'leniencia' => ['tom' => '', 'icone' => 'acordo', 'forte' => 'Acordo não é punição.', 'texto' => 'A empresa colaborou e assumiu compromissos.'],
            $chave === 'pep_cgu' => ['tom' => '', 'icone' => 'identidade', 'forte' => 'O nome e parte do CPF coincidem.', 'texto' => 'Confirme antes de concluir.'],
            in_array($chave, self::POR_NOME, true) => ['tom' => '', 'icone' => 'identidade', 'forte' => 'Só o nome coincide.', 'texto' => 'Confirme antes de concluir.'],
            default => null,
        };
    }

    private static function classe(string $tipo): ?string
    {
        return match (true) {
            preg_match('/inid[oô]ne/iu', $tipo) === 1 => 'inidoneidade',
            preg_match('/suspens/iu', $tipo) === 1 => 'suspensao',
            preg_match('/impedi|proibi/iu', $tipo) === 1 => 'impedimento',
            default => null,
        };
    }

    /** Onde a sanção vale, pela lei que a fundamenta. Na 8.666 o alcance é discutido: não afirmamos. */
    private static function alcance(?string $classe, string $lei): string
    {
        if ($classe === 'inidoneidade') {
            return 'Vale em todo o país';
        }
        $numero = preg_match('/LEI\s+(?:N[ºO.]*\s*)?([\d.]+)/iu', $lei, $m) ? str_replace('.', '', $m[1]) : '';

        return match (true) {
            $classe === null => '',
            $numero === '13303' => 'Vale só no órgão que puniu',
            $classe === 'impedimento' && in_array($numero, ['14133', '10520'], true) => 'Vale no governo que puniu',
            default => '',
        };
    }

    private static function porNome(string $chave, array $r, callable $texto): array
    {
        $score = is_numeric($s = $r['search_score'] ?? $r['score'] ?? null) ? max(0, min(100, (int) round((float) $s))) : null;

        return ['icone' => 'globo', 'parte' => $score, 'apoio' => $chave === 'pep_cgu' ? ($texto('nome') ?? '') : ($texto('origem') ?? $texto('address') ?? $texto('nationality') ?? ''),
            'meio' => $chave === 'icij_offshore_leaks' ? [$texto('endereco_pais') ?? '', '']
                : [$texto('program') ?? $texto('programa') ?? $texto('funcao') ?? $texto('un_list_type') ?? '', $texto('list') ?? ''],
            'fim' => $score === null ? ['', ''] : [$score.'%', $score === 100 ? 'Mesmo Nome' : 'Nome Parecido']];
    }

    /** @return array{fim: array{string, string}, parte: ?int} */
    private static function prazo(?string $inicio, ?string $fim): array
    {
        $dia = fn (?string $d) => ($o = TextoComprovante::ordemData($d)) !== '' ? Carbon::createFromFormat('!Ymd', $o, 'UTC') : null;
        if (! ($termino = $dia($fim))) {
            return ['fim' => ['Sem Prazo', 'Até ser retirada'], 'parte' => 100];
        }
        $hoje = Carbon::createFromFormat('!Ymd', now('America/Sao_Paulo')->format('Ymd'), 'UTC');
        $data = 'Até '.$termino->format('d/m/Y');
        if ($termino->lt($hoje)) {
            return ['fim' => [$data, 'Encerrada'], 'parte' => 100];
        }
        $falta = $hoje->diff($termino);
        $resta = match (true) {
            $falta->y > 0 => self::contar($falta->y, 'ano', 'anos'),
            $falta->m > 0 => self::contar($falta->m, 'mês', 'meses'),
            $falta->d > 0 => self::contar($falta->d, 'dia', 'dias'),
            default => '',
        };
        $comeco = $dia($inicio);
        $duracao = $comeco ? $comeco->diffInDays($termino) : 0;

        return ['fim' => [$data, $resta === '' ? 'Termina Hoje' : (str_starts_with($resta, '1 ') ? 'Falta ' : 'Faltam ').$resta],
            'parte' => $duracao > 0 ? (int) max(2, min(100, round(100 * $comeco->diffInDays($hoje) / $duracao))) : null];
    }

    private static function contar(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }
}
