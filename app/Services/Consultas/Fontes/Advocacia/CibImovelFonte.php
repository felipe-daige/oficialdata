<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * CIB do imóvel: o Cadastro Imobiliário Brasileiro (LC 214/2025, formato
 * `AAAAAAA-D`), pela tela "Consultar e Gerir Imóveis" da Receita (Sinter).
 *
 * Responde se o imóvel já tem CIB e o que a PREFEITURA cadastrou: situação, áreas, tipo, ano e
 * endereço. 🔴 **Não mostra o dono**, nem matrícula, valor venal ou ITBI (FAQ da Receita, 10/07/2026):
 * o bloco carrega o `aviso_dono` para nenhuma tela esquecer disso.
 *
 * Entrada: o próprio CIB (`cib`, a mesma chave do CAFIR, porque o CIB unificou o código rural e o
 * urbano) ou a cidade, a UF e a inscrição do IPTU (`imovel_municipio`, `imovel_uf`,
 * `inscricao_imobiliaria`). Com os dois, vale o CIB.
 *
 * A origem não emite documento (o e-CIB deu 500 na recon): o comprovante é o NOSSO, em ficha, pelos
 * dois contratos abaixo. Provider `receita_cib` (`CibImovelProvider`). Doc:
 * docs/provedores/receita-federal/cib.md.
 */
class CibImovelFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public const AVISO_DONO = 'O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.';

    public function chave(): string
    {
        return 'cib_imovel';
    }

    public function slug(): string
    {
        return 'receita-federal/cib';
    }

    /** O alvo é o imóvel; a pessoa do lote é só quem pede. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cib_imovel', 1.00);
    }

    public function provider(): string
    {
        return 'receita_cib';
    }

    /** Sem revenda e sem token: só a liberação ao público, depois da prova real. */
    public function pronta(): bool
    {
        return $this->validadaParaPublico();
    }

    /** CIB sem pontuação e em maiúscula (7 letras ou números + dígito), ou `null`. */
    public static function cibDe(array $alvo): ?string
    {
        $cib = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($alvo['cib'] ?? '')));

        return strlen($cib) === 8 ? $cib : null;
    }

    /** A mesma intenção em todas as entregas do job, sem expor o imóvel no nome do arquivo. */
    public function pedidoId(int $lote, string $tipo, int $id): string
    {
        return (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL, "oficialdata:cib:{$lote}:{$tipo}:{$id}");
    }

    public function params(array $alvo): array
    {
        if (($cib = self::cibDe($alvo)) !== null) {
            return ['cib' => $cib];
        }

        return [
            'municipio' => trim((string) preg_replace('/\s+/', ' ', (string) ($alvo['imovel_municipio'] ?? ''))),
            'uf' => strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            'inscricao' => trim((string) ($alvo['inscricao_imobiliaria'] ?? '')),
        ];
    }

    public function aplicavelPara(array $alvo): bool
    {
        if (self::cibDe($alvo) !== null) {
            return true;
        }
        $p = $this->params($alvo);

        return $p['municipio'] !== '' && strlen($p['uf']) === 2 && $p['inscricao'] !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe o CIB ou a cidade, a UF e a inscrição do IPTU.';
    }

    protected function mapearSucesso(array $data): array
    {
        if (($data['tipoCadastro'] ?? null) === 'rural') {
            return $this->mapearRural($data);
        }
        $cib = self::cibDe($data);
        $municipio = $this->titulo($data['municipio'] ?? null);

        return [
            'cib' => $cib === null ? null : substr($cib, 0, 7).'-'.substr($cib, 7),
            'situacao' => $this->texto($data['situacaoCadastral'] ?? null),
            'inscricao_imobiliaria' => $this->texto($data['inscricaoImobiliaria'] ?? null),
            'municipio' => $municipio,
            'uf' => $this->texto($data['uf'] ?? null),
            'ibge' => $this->texto($data['ibge'] ?? ($data['municipio_ibge'] ?? null)),
            'endereco' => $this->endereco($data),
            // Rua e número à parte (22/12/2026): a conferência com a matrícula compara um e outro.
            'logradouro' => trim($this->titulo($data['tipoLogradouro'] ?? null).' '.$this->titulo($data['nomeLogradouro'] ?? null)) ?: null,
            'numero' => $this->texto($data['numeroImovel'] ?? null),
            'cep' => $this->texto($data['cep'] ?? null),
            'tipo_imovel' => $this->texto($data['tipoImovel'] ?? null),
            'tipologia' => $this->texto($data['tipologiaArquitetonica'] ?? null),
            'ano_construcao' => is_numeric($data['anoConstrucao'] ?? null) && (int) $data['anoConstrucao'] > 0 ? (int) $data['anoConstrucao'] : null,
            'area_terreno' => $this->area($data['areaTerreno'] ?? null),
            'area_construida' => $this->area($data['areaConstruida'] ?? null),
            'area_privativa' => $this->area($data['areaPrivativa'] ?? null),
            'area_comum' => $this->area($data['areaComum'] ?? null),
            'fracao_ideal' => $this->area($data['fracaoIdeal'] ?? null),
            'origem_dados' => $municipio === null ? 'Prefeitura, via Sinter/Receita Federal' : "Prefeitura de {$municipio}, via Sinter/Receita Federal",
            'aviso_dono' => self::AVISO_DONO,
        ];
    }

    /**
     * Imóvel rural (25/12/2026): o CIB unificou o NIRF, e a mesma tela logada devolve o cadastro rural da Receita e do
     * Incra (`imovel/rural/cib/{cib}`): denominação, área em hectares, situação, município da sede, o código do imóvel no
     * SNCR (o número do CCIR) e a certificação do georreferenciamento. Também sem o dono.
     */
    private function mapearRural(array $d): array
    {
        $cib = self::cibDe($d);
        $cert = is_array($d['certificacao'] ?? null) ? $d['certificacao'] : [];

        return [
            'tipo_cadastro' => 'rural',
            'cib' => $cib === null ? null : substr($cib, 0, 7).'-'.substr($cib, 7),
            'situacao' => $this->texto($d['situacaoCadastral'] ?? null),
            'tipo_imovel' => 'Rural',
            'denominacao' => $this->titulo($d['denominacao'] ?? null),
            'localizacao' => $this->texto($d['localizacao'] ?? null),
            'area_total_ha' => $this->area($d['areaTotalHa'] ?? null),
            'codigo_incra' => $this->texto($d['codigoIncra'] ?? null),
            'municipio' => $this->titulo($d['municipio'] ?? null),
            'uf' => $this->texto($d['uf'] ?? null),
            'ibge' => $this->texto($d['ibge'] ?? null),
            'parcelas' => is_numeric($d['parcelas'] ?? null) ? (int) $d['parcelas'] : null,
            'georreferenciado' => ($d['temGeo'] ?? null) === true,
            'certificacao' => $this->texto($cert['status'] ?? null),
            'certificacao_data' => $this->texto($cert['dataAprovacao'] ?? null),
            'origem_dados' => 'Receita Federal e Incra, via Sinter',
            'aviso_dono' => self::AVISO_DONO,
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);

        // O "não encontrado" também precisa lembrar que o CIB não diz quem é o dono.
        if ($status === 'nao_encontrado' && isset($bloco[$this->chave()])) {
            $bloco[$this->chave()]['aviso_dono'] = self::AVISO_DONO;
        }

        return $bloco;
    }

    /** O cadastro sai em ficha (`fichasComprovante`), não em tabela de `registros[]`. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $v = fn (string $k) => isset($bloco[$k]) && is_scalar($bloco[$k]) ? (string) $bloco[$k] : '';
        $m2 = fn (string $k) => isset($bloco[$k]) && is_numeric($bloco[$k])
            ? number_format((float) $bloco[$k], 2, ',', '.').' m²'
            : '';

        if (($bloco['status_consulta'] ?? null) === 'NAO_ENCONTRADO') {
            return [[
                'titulo' => 'Cadastro Imobiliário Brasileiro (CIB)',
                'meta' => $v('mensagem') ?: null,
                'itens' => [['rotulo' => 'Aviso', 'valor' => self::AVISO_DONO]],
                'listas' => [],
            ]];
        }

        if (($bloco['tipo_cadastro'] ?? null) === 'rural') {
            $ha = fn (string $k) => isset($bloco[$k]) && is_numeric($bloco[$k]) ? number_format((float) $bloco[$k], 4, ',', '.').' ha' : '';
            $data = fn (string $k) => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v($k), $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $v($k);

            return [
                [
                    'titulo' => 'Imóvel rural',
                    'meta' => $v('origem_dados') ?: null,
                    'itens' => [
                        ['rotulo' => 'CIB', 'valor' => $v('cib'), 'mono' => true],
                        ['rotulo' => 'Denominação', 'valor' => $v('denominacao')],
                        ['rotulo' => 'Situação', 'valor' => $v('situacao')],
                        ['rotulo' => 'Área total', 'valor' => $ha('area_total_ha')],
                        ['rotulo' => 'Código do imóvel no Incra (CCIR)', 'valor' => $v('codigo_incra'), 'mono' => true],
                    ],
                    'listas' => [],
                ],
                [
                    'titulo' => 'Localização',
                    'meta' => null,
                    'itens' => [
                        ['rotulo' => 'Município da sede', 'valor' => trim($v('municipio').($v('uf') !== '' ? '/'.$v('uf') : ''), '/')],
                        ['rotulo' => 'Localização', 'valor' => $v('localizacao')],
                        ['rotulo' => 'Parcelas', 'valor' => $v('parcelas')],
                        ['rotulo' => 'Georreferenciamento', 'valor' => trim($v('certificacao').($v('certificacao_data') !== '' ? ' em '.$data('certificacao_data') : ''))],
                    ],
                    'listas' => [],
                ],
                [
                    'titulo' => 'Aviso',
                    'meta' => null,
                    'itens' => [['rotulo' => 'Dono', 'valor' => self::AVISO_DONO]],
                    'listas' => [],
                ],
            ];
        }

        return [
            [
                'titulo' => 'Imóvel',
                'meta' => $v('origem_dados') ?: null,
                'itens' => [
                    ['rotulo' => 'CIB', 'valor' => $v('cib'), 'mono' => true],
                    ['rotulo' => 'Situação', 'valor' => $v('situacao')],
                    ['rotulo' => 'Inscrição do IPTU', 'valor' => $v('inscricao_imobiliaria'), 'mono' => true],
                    ['rotulo' => 'Tipo', 'valor' => $v('tipo_imovel')],
                    ['rotulo' => 'Tipologia', 'valor' => $v('tipologia')],
                    ['rotulo' => 'Ano de construção', 'valor' => $v('ano_construcao')],
                ],
                'listas' => [],
            ],
            [
                'titulo' => 'Endereço',
                'meta' => null,
                'itens' => [
                    ['rotulo' => 'Endereço', 'valor' => $v('endereco')],
                    ['rotulo' => 'CEP', 'valor' => $v('cep')],
                    ['rotulo' => 'Município', 'valor' => trim($v('municipio').($v('uf') !== '' ? '/'.$v('uf') : ''), '/')],
                ],
                'listas' => [],
            ],
            [
                'titulo' => 'Áreas',
                'meta' => 'Área sem valor não foi informada pela prefeitura.',
                'itens' => [
                    ['rotulo' => 'Área do terreno', 'valor' => $m2('area_terreno')],
                    ['rotulo' => 'Área construída', 'valor' => $m2('area_construida')],
                    ['rotulo' => 'Área privativa', 'valor' => $m2('area_privativa')],
                    ['rotulo' => 'Área comum', 'valor' => $m2('area_comum')],
                    ['rotulo' => 'Fração ideal', 'valor' => $v('fracao_ideal')],
                ],
                'listas' => [],
            ],
            [
                'titulo' => 'Aviso',
                'meta' => null,
                'itens' => [['rotulo' => 'Dono', 'valor' => self::AVISO_DONO]],
                'listas' => [],
            ],
        ];
    }

    /** Logradouro, número, complemento e bairro, separados por vírgula; nomes em caixa de título. */
    private function endereco(array $d): ?string
    {
        $rua = trim($this->titulo($d['tipoLogradouro'] ?? null).' '.$this->titulo($d['nomeLogradouro'] ?? null));
        $partes = array_filter([
            $rua,
            $this->texto($d['numeroImovel'] ?? null),
            $this->texto($d['complementoEndereco'] ?? null),
            $this->titulo($d['bairro'] ?? null),
        ], fn ($p) => $p !== null && $p !== '');

        return $partes === [] ? null : implode(', ', $partes);
    }

    /** Área `0` ou vazia é "não informada": a prefeitura do Rio manda `areaTerreno: 0.0` para apartamento. */
    private function area(mixed $valor): ?float
    {
        return is_numeric($valor) && (float) $valor > 0 ? (float) $valor : null;
    }

    private function texto(mixed $valor): ?string
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';

        return $t === '' ? null : $t;
    }

    private function titulo(mixed $valor): ?string
    {
        $t = $this->texto($valor);
        if ($t === null) {
            return null;
        }
        $t = mb_convert_case(mb_strtolower($t), MB_CASE_TITLE, 'UTF-8');

        // Preposições em minúscula: "Rua Conde de Bonfim", não "Conde De Bonfim".
        return (string) preg_replace_callback('/(?<=\s)(De|Da|Do|Das|Dos|E)(?=\s)/u', fn ($m) => mb_strtolower($m[1]), $t);
    }
}
