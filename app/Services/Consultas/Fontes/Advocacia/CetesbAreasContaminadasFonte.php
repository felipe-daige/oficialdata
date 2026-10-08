<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Áreas contaminadas e reabilitadas da CETESB (estado de São Paulo), por NOME.
 *
 * Irmã do `cetesb_licenciamento` no assunto e oposta dele na chave de busca: o licenciamento entra
 * por CNPJ; **este cadastro não tem documento nenhum**. A relação publicada traz razão social,
 * endereço e classificação da área — não o CNPJ do responsável (medido em 2026-08-26, contrato em
 * `docs/provedores/cetesb/cetesb-areas-contaminadas.md`). Duas consequências que precisam sobreviver
 * ao código e à tela:
 *
 * 🔴 **O resultado é INDÍCIO, não certidão sobre o documento consultado.** Nunca dizer "o CNPJ X
 * tem passivo ambiental" — o que se afirma é "N área(s) em nome semelhante ao do consultado".
 * Falso-positivo é estrutural: a base tem 231 nomes repetidos e 3.401 registros contendo `POSTO`.
 *
 * 🔴 **PF entra pelo mesmo caminho que PJ.** Não existe campo de documento para discriminar, então
 * gate de tipo de pessoa aqui não teria o que proteger (ao contrário do licenciamento, cujo `cgc`
 * é um índice de CNPJ — ver `CetesbLicenciamentoFonte`).
 *
 * É fonte de **DADO**, como as outras duas ambientais estaduais: `status_consulta`, sem
 * Positiva/Negativa. Um veredito aqui carimbaria irregularidade a partir de um casamento de nome.
 * Também **não é certidão** — a CETESB não emite documento por esta via, e a origem servida
 * (DataGEO/SEMIL) é a infraestrutura de dados espaciais do estado, não um cartório.
 *
 * Cobertura: **só o estado de São Paulo.** Origem gratuita — custo de provedor R$ 0.
 */
class CetesbAreasContaminadasFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    /**
     * Tokens de cauda que a razão social carrega e a base NÃO grafa igual (`EATON LTDA.` com ponto,
     * `S/A` com barra). Filtrar com a razão social inteira quase nunca casa; o que vai para o
     * `ILIKE` é o núcleo — o que sobra depois de descascar a cauda.
     */
    private const SUFIXOS = [
        'LTDA', 'LIMITADA', 'SA', 'S', 'A', 'ME', 'EPP', 'EIRELI', 'MEI', 'EI', 'SS', 'CIA',
        'FILIAL', 'MATRIZ', 'EM', 'RECUPERACAO', 'RECUPERAÇÃO', 'JUDICIAL', 'EXTRAJUDICIAL',
        'FALIDA', 'MASSA', 'DE', 'DA', 'DO', 'E',
    ];

    /**
     * Teto de tokens do núcleo — o filtro é `%núcleo%`, então cortar a CAUDA só aumenta o
     * casamento: `%TELECOMUNICACOES DE SAO%` casa a linha que grafa `... DE SAO PAULO S.A.`,
     * enquanto o nome inteiro exigiria a mesma pontuação e o mesmo sufixo que a base não usa.
     * Três tokens ainda identificam (`COMERCIAL DE ALIMENTOS`, `MONDELEZ BRASIL`) e param antes
     * do trecho que cada cadastro grafa à sua maneira.
     *
     * 🔴 Isso não vira busca por marca: `PETROLEO BRASILEIRO S A PETROBRAS` (a razão social da
     * matriz na RFB) continua NÃO casando `PETROBRAS DISTRIBUIDORA`, e está certo — a área é da
     * distribuidora, que é outro CNPJ. Aproximar por apelido comercial atribuiria passivo de uma
     * empresa a outra.
     */
    private const MAX_TOKENS_NUCLEO = 3;

    /** Núcleo mais curto que se aceita pesquisar. `%SA%` casaria a base inteira. */
    private const MIN_CARACTERES_NUCLEO = 4;

    public function chave(): string
    {
        return 'cetesb_areas_contaminadas';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'datageo';
    }

    public function slug(): string
    {
        return 'datageo/areas-contaminadas';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * `nome` é o núcleo da razão social; `municipio` só entra quando o alvo é de SP.
     *
     * 🔴 **Município de alvo de FORA de SP nunca vai para o filtro.** A base é paulista: filtrar
     * `Municipio` por Curitiba devolveria zero SEMPRE, e o zero aqui vira "nenhuma área" — um
     * falso negativo sobre passivo ambiental. Alvo de outra UF consulta o estado inteiro, que é
     * justamente o caso que interessa descobrir (filial ou terreno em SP).
     */
    public function params(array $alvo): array
    {
        $nucleo = $this->nucleo($this->nomeDoAlvo($alvo));

        if ($nucleo === '') {
            return [];
        }

        $params = ['nome' => $nucleo];

        $uf = strtoupper(trim((string) ($alvo['uf'] ?? $alvo['estado'] ?? '')));
        $municipio = trim((string) ($alvo['municipio'] ?? ''));

        if ($uf === 'SP' && $municipio !== '') {
            $params['municipio'] = $municipio;
        }

        return $params;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * A CETESB não emite documento por esta via — o comprovante é nosso, com estas colunas.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`:
     * chave sem rótulo é descartada em silêncio.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'area' => 'Área',
            'municipio' => 'Município',
            'endereco' => 'Endereço',
            'bairro' => 'Bairro',
            'cep' => 'CEP',
            'atividade' => 'Atividade',
            'classificacao' => 'Classificação',
            'classificacao_em' => 'Classificada em',
            'grupo_contaminante' => 'Contaminante',
            'meios_impactados' => 'Meios impactados',
            'coordenadas' => 'Coordenadas',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cetesb_areas_contaminadas', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ($this->params($alvo)['nome'] ?? '') !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O cadastro de áreas contaminadas da CETESB não tem CNPJ nem CPF: a busca é por nome, '
            .'e o consultado precisa ter razão social ou nome com pelo menos '
            .self::MIN_CARACTERES_NUCLEO.' caracteres úteis.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'nome' => (string) ($raw['nome_pesquisado'] ?? ''),
                'total_areas' => (int) ($raw['total_areas'] ?? count($registros)),
                'total_registros' => (int) ($raw['total_areas'] ?? count($registros)),
                'areas_detalhadas' => count($registros),
                'areas_omitidas' => (int) ($raw['areas_omitidas'] ?? 0),
                'classificacoes' => $this->classificacoes($registros),
                'registros' => $registros,
                'mensagem' => $this->resumo($raw, $registros),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'nome' => (string) ($raw['nome_pesquisado'] ?? ''),
                'total_areas' => 0,
                'total_registros' => 0,
                'registros' => [],
                // Texto deliberadamente descritivo: NÃO afirma regularidade ambiental. O cadastro
                // casa por nome e cobre um estado só — ausência aqui não é ausência de passivo.
                'mensagem' => 'Nenhuma área em nome semelhante ao do consultado consta no cadastro de '
                    .'áreas contaminadas da CETESB. A consulta cobre apenas o estado de São Paulo, casa '
                    .'por NOME (não há CNPJ/CPF na base) e não atesta ausência de passivo ambiental.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
        return [];
    }

    /**
     * Uma linha por área. Tabela PLANA: o presenter renderiza por `blocoConsultaPublica`, que lê
     * `registros[]` e rotula coluna a coluna — payload aninhado cairia no `blocoCertidao` e a
     * relação inteira seria descartada.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['areas'] ?? []) as $area) {
            if (! is_array($area)) {
                continue;
            }

            $linhas[] = array_filter([
                'area' => $this->texto($area['Razao_Social'] ?? null),
                'municipio' => $this->texto($area['Municipio'] ?? null),
                'endereco' => $this->endereco($area),
                // `Bairro` é vazio em boa parte da base e `Distrito` costuma ser o que sobrou.
                'bairro' => $this->texto($area['Bairro'] ?? null) ?? $this->texto($area['Distrito'] ?? null),
                'cep' => $this->cep($area['CEP'] ?? null),
                'atividade' => $this->texto($area['Atividade'] ?? null),
                'classificacao' => $this->texto($area['Classificacao_Atual'] ?? null),
                'classificacao_em' => $this->data($area['Data_Classificacao'] ?? null),
                // `Contaminante` é quase sempre vazia; quem carrega conteúdo é o grupo.
                'grupo_contaminante' => $this->texto($area['Grupo_Contaminante'] ?? null)
                    ?? $this->texto($area['Contaminante'] ?? null),
                'meios_impactados' => $this->texto($area['Meios_Impactados'] ?? null),
                'coordenadas' => $this->coordenadas($area),
                'atualizado_em' => $this->data($area['Data_Atualizacao'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * Contagem por classificação — o vocabulário é fechado (AR, AME, ACRe, ACRi, ACI, ACRu) e é o
     * que diz se a área está reabilitada ou em remediação. Conta só o que foi DETALHADO.
     *
     * @param  list<array<string, string>>  $registros
     * @return array<string, int>
     */
    private function classificacoes(array $registros): array
    {
        $contagem = [];

        foreach ($registros as $registro) {
            $classificacao = $registro['classificacao'] ?? null;

            if (is_string($classificacao) && $classificacao !== '') {
                $contagem[$classificacao] = ($contagem[$classificacao] ?? 0) + 1;
            }
        }

        arsort($contagem);

        return $contagem;
    }

    /** Logradouro e complemento numa coluna só — `Localizacao` repete o `Endereco` na base. */
    private function endereco(array $area): ?string
    {
        $partes = array_filter([
            $this->texto($area['Endereco'] ?? null) ?? $this->texto($area['Localizacao'] ?? null),
            $this->texto($area['Complemento'] ?? null),
        ], fn ($v) => $v !== null);

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /**
     * A base grafa CEP de 7 e de 8 dígitos, com e sem hífen e com espaço à direita. Formata só o
     * que tem 8 dígitos; o resto sai como veio, porque inventar dígito seria pior que exibir o
     * defeito da origem.
     */
    private function cep(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $texto);

        return strlen((string) $digitos) === 8
            ? substr((string) $digitos, 0, 5).'-'.substr((string) $digitos, 5)
            : $texto;
    }

    /**
     * `Mon d yyyy h:mmAM`, em inglês — não é `d/m/Y` nem `m/d/Y`, então `Carbon::parse` do
     * [[project-databr-parse-icone-painel]] não se aplica aqui. E a base tem 3 linhas com ano
     * impossível (`2102`, `3024`, `9022`): fora da janela plausível, o valor sai CRU, para o
     * defeito da origem aparecer em vez de virar uma data inventada.
     */
    private function data(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        $timestamp = strtotime($texto);

        if ($timestamp === false) {
            return $texto;
        }

        $ano = (int) date('Y', $timestamp);

        return $ano >= 1900 && $ano <= ((int) date('Y') + 1)
            ? date('d/m/Y', $timestamp)
            : $texto;
    }

    /** `lat, lon` com 6 casas (~10 cm) — é o que permite conferir a área no mapa. */
    private function coordenadas(array $area): ?string
    {
        $lat = $area['latitude'] ?? null;
        $lon = $area['longitude'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        return number_format((float) $lat, 6, '.', '').', '.number_format((float) $lon, 6, '.', '');
    }

    private function texto(mixed $valor): ?string
    {
        if (! is_scalar($valor)) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * @param  list<array<string, string>>  $registros
     */
    private function resumo(array $raw, array $registros): string
    {
        $total = (int) ($raw['total_areas'] ?? count($registros));
        $nome = (string) ($raw['nome_pesquisado'] ?? '');
        $municipio = trim((string) ($raw['municipio'] ?? ''));

        $texto = $total === 1
            ? '1 área com nome semelhante a "'.$nome.'"'
            : "{$total} áreas com nome semelhante a \"{$nome}\"";

        $texto .= $municipio !== ''
            ? " no cadastro de áreas contaminadas da CETESB, no município de {$municipio}."
            : ' no cadastro de áreas contaminadas da CETESB (estado de São Paulo).';

        $omitidas = (int) ($raw['areas_omitidas'] ?? 0);
        if ($omitidas > 0) {
            $texto .= " {$omitidas} área(s) não foram detalhadas por limite da consulta.";
        }

        // A ressalva anda junto do número, e não só no rodapé do card: quem lê "12 áreas" precisa
        // ler na mesma frase que o casamento é por nome.
        $texto .= ' O cadastro não registra CNPJ nem CPF: o casamento é por NOME, então confira '
            .'endereço e município antes de atribuir a área ao consultado.';

        return $texto;
    }

    /** Razão social primeiro, nome depois — o dump da RFB preenche um ou outro. */
    private function nomeDoAlvo(array $alvo): string
    {
        foreach (['razao_social', 'nome', 'nome_fantasia'] as $campo) {
            $valor = trim((string) ($alvo[$campo] ?? ''));

            if ($valor !== '') {
                return $valor;
            }
        }

        return '';
    }

    /**
     * Descasca a razão social até o núcleo: pontuação vira espaço, sufixo societário sai da CAUDA
     * (só da cauda — `SA` no meio de `SA PAULO ALIMENTOS` é nome, não tipo societário) e o que
     * sobra é cortado em `MAX_TOKENS_NUCLEO`.
     */
    private function nucleo(string $nome): string
    {
        $limpo = preg_replace('/[^\p{L}\p{N}\s&]/u', ' ', mb_strtoupper(trim($nome), 'UTF-8'));
        $tokens = preg_split('/\s+/', trim((string) $limpo), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        while (count($tokens) > 1 && in_array(end($tokens), self::SUFIXOS, true)) {
            array_pop($tokens);
        }

        $nucleo = implode(' ', array_slice($tokens, 0, self::MAX_TOKENS_NUCLEO));

        return mb_strlen(str_replace(' ', '', $nucleo), 'UTF-8') >= self::MIN_CARACTERES_NUCLEO
            ? $nucleo
            : '';
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
