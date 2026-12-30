<?php

namespace App\Services\Investigacao;

use App\Models\Processo;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\MotivoCepim;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\Pdf\TextoComprovante;
use App\Support\TextoOficial;

/**
 * Cada registro que as fontes de Integridade acharam (sanção, condenação, acordo, lista) e cada base
 * das certidões consolidadas do TCU e da CGU, no formato da peça `sancaoEstudio` (estudio-resultados.js).
 */
final class SancaoEstudio
{
    /** A resposta lista as bases verificadas, não apontamentos: cada linha leva o veredito dela. */
    private const CONSOLIDADAS = ['certidao_tcu', 'cgu_cnc', 'cgu_cnc_agente_publico'];

    private const ORGAO = ['orgao_sancionador', 'orgao_superior', 'orgao_responsavel', 'orgao_apenador', 'orgao'];

    /** O que o registro é, na linha de apoio. */
    private const TIPO = ['tipo', 'motivo', 'tipo_apenacao', 'funcao', 'descricao', 'program', 'programa'];

    private const INICIO = ['data_inicio', 'inicio', 'entrada_cadastro', 'inclusao_data', 'data_inclusao', 'listed_on', 'data_transito_julgado', 'data'];

    private const FIM = ['data_termino', 'saida_cadastro', 'fim'];

    /** Fontes cuja data final é a da própria sanção. */
    public const COM_VIGENCIA = ['ceis', 'cnep', 'ceaf', 'tce_sp_apenados', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado'];

    /** Campo => rótulo, na ordem da tela. Somam-se as colunas que a própria fonte declara. */
    private const CAMPOS = [
        'tipo' => 'Tipo', 'motivo' => 'Motivo', 'tipo_apenacao' => 'Tipo de Apenação', 'funcao' => 'Função', 'descricao' => 'Descrição',
        'valor_multa' => 'Valor da Multa', 'situacao' => 'Situação', 'data' => 'Data', 'data_inicio' => 'Início', 'data_termino' => 'Término',
        'inicio' => 'Início', 'fim' => 'Término', 'entrada_cadastro' => 'Entrada no Cadastro', 'saida_cadastro' => 'Saída do Cadastro',
        'data_transito_julgado' => 'Trânsito em Julgado', 'efeito_eleitoral_ate' => 'Efeito Eleitoral Até',
        'processo' => 'Processo', 'numero_processo' => 'Processo', 'acordao' => 'Acórdão', 'numero_auto' => 'Auto', 'condenacao' => 'Condenação',
        'convenio' => 'Convênio', 'uf' => 'Estado', 'estado' => 'Estado', 'municipio' => 'Município',
        'nome' => 'Nome', 'nome_informado' => 'Nome Informado pelo Órgão', 'nome_beneficiario' => 'Nome Informado pelo Órgão',
        'nome_autuado' => 'Autuado', 'cpf_cnpj' => 'Documento', 'cnpj_cpf' => 'Documento', 'cnpj' => 'CNPJ', 'cpf' => 'CPF',
        'empresas' => 'Empresas do Acordo', 'convenio_objeto' => 'Objeto do Convênio', 'fundamentacao_legal' => 'Fundamentação Legal',
        'data_publicacao_sentenca' => 'Publicação da Sentença', 'status_debito' => 'Situação do Débito', 'bioma' => 'Bioma',
        'estabelecimento' => 'Estabelecimento', 'trabalhadores_envolvidos' => 'Trabalhadores', 'ano_acao' => 'Ano da Ação', 'cnae' => 'CNAE',
        'decisao_data' => 'Decisão', 'inclusao_data' => 'Inclusão na Lista', 'lista_data' => 'Data da Lista',
        'nome_principal' => 'Nome na Lista', 'nome_casado' => 'Nome que Coincidiu', 'name' => 'Nome na Lista', 'address' => 'Endereço', 'type' => 'Tipo',
        'program' => 'Programa', 'programa' => 'Programa', 'list' => 'Lista', 'un_list_type' => 'Lista', 'list_type' => 'Tipo de Lista',
        'reference_number' => 'Referência', 'referencia' => 'Referência', 'medidas' => 'Medidas', 'listed_on' => 'Incluído em', 'data_inclusao' => 'Incluído em',
        'nationality' => 'Nacionalidade', 'designation' => 'Cargo', 'apelidos' => 'Outros Nomes', 'aliases' => 'Outros Nomes',
        'endereco_pais' => 'País', 'origem' => 'Origem', 'fim_carencia' => 'Fim da Carência', 'cpf_mascarado' => 'CPF Parcial',
        'emissor' => 'Emissor', 'resultado_consulta' => 'Resultado', 'observacao' => 'Observação',
    ];

    public static function ehFonte(string $chave): bool
    {
        return in_array($chave, self::CONSOLIDADAS, true) || FamiliaEstudio::categoria($chave) === 'integridade';
    }

    /**
     * `null` quando não há registro para mostrar: nada consta, sem resposta ou fonte de outro assunto.
     *
     * @return array{total: int, por_orgao: bool, vigentes: int, registros: list<array>, descricao: string, colunas: list<string>, selo: array, aviso: ?array}|null
     */
    public static function ler(string $chave, array $bloco): ?array
    {
        if (! self::ehFonte($chave)) {
            return null;
        }
        $consolidada = in_array($chave, self::CONSOLIDADAS, true);
        $lista = ($bloco['bases_consultadas'] ?? null) ?: (($bloco['registros'] ?? null) ?: ($bloco['processos'] ?? []));
        $lista = array_values(array_filter((array) $lista, fn ($r) => is_array($r) && array_filter($r, 'filled')));
        if (! $lista || (! $consolidada && (! empty($bloco['nada_consta'])
            || preg_match('/^(negativ|indetermin|indispon)/iu', (string) ($bloco['status'] ?? ''))))) {
            return null;
        }
        $colunas = self::CAMPOS;
        $fonte = app(FonteRegistry::class)->todas()[$chave] ?? null;
        if ($fonte instanceof FonteSemComprovanteDaOrigem) {
            $colunas += $fonte->colunasComprovante();
        }
        $registros = array_map(fn ($r) => $consolidada ? self::base($r, $colunas) : self::registro($chave, $r, $colunas), $lista);

        $total = $consolidada ? count(array_filter($registros, fn ($r) => ($r['selo'][0] ?? null) === 'at'))
            : max(count($registros), (int) ($bloco['total_registros'] ?? 0), (int) ($bloco['total_processos'] ?? 0));

        return [
            'total' => $total,
            'por_orgao' => ! $consolidada && (bool) array_intersect_key($lista[0], array_flip(self::ORGAO)),
            'vigentes' => count(array_filter($registros, fn ($r) => ($r['selo'][1] ?? null) === 'Vigente')),
            'registros' => $registros,
        ] + LinhaSancao::fonte($chave, $registros, $total, $consolidada);
    }

    private static function registro(string $chave, array $r, array $colunas): array
    {
        $texto = fn (string $campo) => self::texto($campo, $r[$campo] ?? null);
        [$campoTitulo, $titulo] = self::primeiro(self::ORGAO, $texto);
        if ($titulo === null) {
            [$campoTitulo, $titulo] = match (true) {
                ($acordao = $texto('acordao')) !== null => ['acordao', 'Acórdão '.$acordao],
                $chave === 'improbidade' && ($processo = $texto('processo')) !== null => ['processo', 'Processo '.$processo],
                $chave === 'ibama_autuacoes' && ($auto = $texto('numero_auto') ?? $texto('numero')) !== null => ['numero_auto', 'Auto de Infração '.$auto],
                default => self::primeiro(['name', 'nome_principal', 'descricao', 'nome', 'estabelecimento', 'processo'], $texto),
            };
        }
        if ($titulo === null && $chave === 'onu_sancoes') {
            $titulo = implode(' ', array_filter(array_map($texto, ['first_name', 'second_name', 'third_name', 'fourth_name']))) ?: null;
        }
        [$campoTipo, $tipo] = self::primeiro(array_diff(self::TIPO, [$campoTitulo]), $texto);
        [, $inicio] = self::primeiro(self::INICIO, $texto);
        [, $fim] = self::primeiro(self::FIM, $texto);
        $selo = null;
        $vigencia = in_array($chave, self::COM_VIGENCIA, true);
        if ($vigencia && ($ordem = TextoComprovante::ordemData($fim)) !== '') {
            $selo = $ordem >= now('America/Sao_Paulo')->format('Ymd') ? ['at', 'Vigente'] : ['nao', 'Encerrada'];
        }

        $lido = [
            'titulo' => $titulo ?? 'Registro', 'tipo' => $tipo ?? '', 'data' => $inicio = TextoComprovante::data($inicio),
            'periodo' => match (true) {
                $vigencia && ($fim = TextoComprovante::data($fim)) !== null => 'Até '.$fim,
                $inicio !== null => ($vigencia ? 'Desde ' : 'Em ').$inicio,
                default => '',
            },
            'selo' => $selo, 'campos' => self::campos($r, $colunas, [$campoTitulo]),
        ];

        return $lido + ['linha' => LinhaSancao::registro($chave, $r, $lido, $texto)];
    }

    private static function base(array $r, array $colunas): array
    {
        $texto = fn (string $campo) => self::texto($campo, $r[$campo] ?? null);
        $resultado = $texto('resultado_consulta') ?? $texto('situacao') ?? 'Sem Resposta';

        $lida = [
            'titulo' => $texto('descricao') ?? $texto('nome') ?? 'Base Consultada', 'tipo' => $texto('emissor') ?? '', 'data' => null, 'periodo' => '',
            'selo' => match (true) {
                preg_match('/nada consta|n[ãa]o consta|n[ãa]o h[áa]|negativ|sem registro/iu', $resultado) === 1 => ['ok', 'Nada Consta'],
                preg_match('/indispon|erro|falha|sem resposta|n[ãa]o respond/iu', $resultado) === 1 => ['nao', 'Sem Resposta'],
                preg_match('/consta|positiv/iu', $resultado) === 1 => ['at', 'Consta'],
                default => ['nao', 'Sem Resposta'],
            },
            'campos' => self::campos($r, $colunas, ['descricao', 'nome']),
        ];

        return $lida + ['linha' => LinhaSancao::base($lida)];
    }

    /** @return list<array{rotulo: string, valor: string}> */
    private static function campos(array $r, array $colunas, array $fora): array
    {
        $campos = [];
        foreach (array_diff_key($colunas, array_flip(array_filter($fora))) as $campo => $rotulo) {
            // Multa zerada é a sanção sem multa (a publicação da decisão), não uma multa de R$ 0,00.
            if (($valor = self::texto($campo, $r[$campo] ?? null)) !== null && ! ($campo === 'valor_multa' && TextoComprovante::centavos($r[$campo]) === 0)) {
                $campos[] = compact('rotulo', 'valor');
            }
        }

        return $campos;
    }

    /** @return array{?string, ?string} O primeiro campo preenchido e o texto dele. */
    private static function primeiro(array $campos, callable $texto): array
    {
        foreach ($campos as $campo) {
            if (($valor = $texto($campo)) !== null) {
                return [$campo, $valor];
            }
        }

        return [null, null];
    }

    private static function texto(string $campo, mixed $valor): ?string
    {
        if (is_array($valor)) {
            return implode(', ', array_filter(array_map(fn ($v) => self::texto($campo, $v), $valor))) ?: null;
        }
        if (! is_scalar($valor) || trim((string) $valor) === '') {
            return null;
        }
        $bruto = (string) $valor;

        return match (true) {
            in_array($campo, self::ORGAO, true) => TextoOficial::nomeEntidade(preg_replace('/\s+-\s+Unidades com vínculo direto$/iu', '', $bruto)),
            $campo === 'motivo' => MotivoCepim::rotulo($bruto),
            $campo === 'descricao' => trim(preg_replace(['/^\d+\s*-\s*/u', '/\s+[–—]\s+/u'], ['', ', '], TextoOficial::transcricao($bruto) ?? '')) ?: null,
            in_array($campo, ['fundamentacao_legal', 'convenio_objeto', 'observacao'], true) => preg_replace('/[;\s]*;\s*/u', '; ', rtrim(TextoOficial::transcricao($bruto) ?? '', '; ')) ?: null,
            in_array($campo, ['processo', 'numero_processo'], true) && strlen(preg_replace('/\D/', '', $bruto)) === 20 => Processo::formatarNumero($bruto),
            default => TextoComprovante::valor($campo, $bruto) ?: null,
        };
    }
}
