<?php

namespace App\Services\Api;

use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Api\Tabela\LeLinhaDoTribunal;
use App\Services\Api\Tabela\LinhaApiTribunal;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\FonteRegistry;
use InvalidArgumentException;

/**
 * Certidão de tribunal cadastrada como LINHA de `config('api_tribunais.certidoes')` (desenho de
 * 21/11/2026, item 3): uma API por certidão, sem uma classe por tribunal.
 *
 * Nada do texto é escrito aqui à mão por tribunal. A doc sai do que a tela já vende:
 * - descrição e especificidades de `advocacia.catalogo_fontes.{chave}`;
 * - dados de pessoa física de `advocacia.requisitos_pf` e `requisitos_pf_alternativos`;
 * - o que a Receita completa no CNPJ (município, endereço) de `dados_receita.fontes`.
 *
 * A chave da linha é a do caminho NOSSO (ex.: `certidao_tjsp_civel_direta`): a comercial do TJSP
 * tem a InfoSimples como provedor, e a faixa de preço sairia a de revenda. Os mapas de requisito
 * são da chave comercial, por isso a leitura cai nela quando a `_direta` não tem entrada.
 */
class EspecificacaoCertidaoTribunalPorLinha extends EspecificacaoApiBase implements EspecificacaoPorLinha
{
    use LeLinhaDoTribunal {
        comLinha as private comLinhaDaTabela;
    }

    /**
     * Parâmetros de pessoa física que alguma certidão de tribunal exige, com a grafia que a fonte
     * lê do alvo. Requisito fora daqui sai com texto genérico e quebra o teste da tabela.
     *
     * @var array<string, array{tipo: string, descricao: string, exemplo: string}>
     */
    private const CAMPOS_PF = [
        'birthdate' => ['tipo' => 'date', 'descricao' => 'Data de nascimento, no formato AAAA-MM-DD.', 'exemplo' => '1980-05-17'],
        'genero' => ['tipo' => 'string', 'descricao' => 'Gênero como consta no documento: `M` ou `F`.', 'exemplo' => 'F'],
        'nome_mae' => ['tipo' => 'string', 'descricao' => 'Nome completo da mãe.', 'exemplo' => 'ANA DE SOUZA LIMA'],
        'nome_pai' => ['tipo' => 'string', 'descricao' => 'Nome completo do pai.', 'exemplo' => 'JOSE CARLOS LIMA'],
        'rg' => ['tipo' => 'string', 'descricao' => 'Número do RG, só dígitos.', 'exemplo' => '123456789'],
        'rg_digito' => ['tipo' => 'string', 'descricao' => 'Dígito do RG, quando houver.', 'exemplo' => '0'],
        'rg_expedicao' => ['tipo' => 'date', 'descricao' => 'Data de expedição do RG, no formato AAAA-MM-DD.', 'exemplo' => '2010-03-01'],
        'orgao_expedidor' => ['tipo' => 'string', 'descricao' => 'Órgão expedidor do RG (ex.: SSP).', 'exemplo' => 'SSP'],
        'uf_rg' => ['tipo' => 'string', 'descricao' => 'UF de expedição do RG, sigla.', 'exemplo' => 'BA'],
        'cin_expedicao' => ['tipo' => 'date', 'descricao' => 'Data de expedição da Carteira de Identidade Nacional (CIN), no formato AAAA-MM-DD.', 'exemplo' => '2024-03-01'],
        'nacionalidade' => ['tipo' => 'string', 'descricao' => 'Nacionalidade (ex.: brasileira).', 'exemplo' => 'brasileira'],
        'estado_civil' => ['tipo' => 'string', 'descricao' => 'Estado civil por extenso: solteiro, casado, divorciado, viúvo ou separado.', 'exemplo' => 'solteiro'],
        'uf_nascimento' => ['tipo' => 'string', 'descricao' => 'UF de nascimento, sigla.', 'exemplo' => 'MG'],
        'uf' => ['tipo' => 'string', 'descricao' => 'UF de domicílio, sigla.', 'exemplo' => 'SP'],
        'titulo_eleitoral' => ['tipo' => 'string', 'descricao' => 'Número do título de eleitor.', 'exemplo' => '012345678901'],
    ];

    public function comLinha(LinhaApiTribunal $linha): static
    {
        if ($linha->chaveFonte === null || $linha->slug === null) {
            throw new InvalidArgumentException(
                "Linha de certidão de {$linha->tribunal} em config/api_tribunais.php precisa de `chave_fonte` e `slug`."
            );
        }

        return $this->comLinhaDaTabela($linha);
    }

    public function slug(): string
    {
        return (string) $this->linha()->slug;
    }

    public function chaveFonte(): ?string
    {
        return $this->linha()->chaveFonte;
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    protected function jurisdicao(): array
    {
        return [$this->uf()];
    }

    public function nome(): string
    {
        $nome = (string) ($this->daChave('consultas.fonte_nome') ?? 'Certidão judicial');

        // "Certidão de Distribuição Criminal (TJBA)" → "Certidão de Distribuição Criminal: TJBA".
        return preg_match('/^(.*\S)\s*\(([^)]+)\)$/u', $nome, $m) ? "{$m[1]}: {$m[2]}" : $nome;
    }

    public function resumo(): string
    {
        $descricao = $this->descricaoDoCatalogo();

        return $descricao !== ''
            ? (preg_split('/(?<=\.)\s/u', $descricao)[0] ?? $descricao)
            : $this->nome().', com o PDF emitido pelo tribunal.';
    }

    public function descricao(): array
    {
        $paragrafos = array_values(array_filter([$this->descricaoDoCatalogo()]));

        $paragrafos[] = match (true) {
            ! $this->aceita('PJ') => 'Só CPF: a origem não emite esta certidão para empresa. Chamada com CNPJ é recusada sem cobrança.',
            ! $this->aceita('PF') => 'Só CNPJ: a origem não emite esta certidão para pessoa física.',
            default => 'Aceita CPF e CNPJ. Para CNPJ basta o documento; para CPF, envie também os dados pessoais marcados como obrigatórios para CPF.',
        };

        $paragrafos[] = 'Quando há emissão, a resposta traz a situação da certidão do '.strtoupper($this->tribunal())
            .' e permite baixar o PDF. A origem não cobra pela certidão. O preço cobre a automação e o arquivamento.';

        return array_map(fn (string $p) => $this->limpo($p), $paragrafos);
    }

    public function parametros(): array
    {
        $parametros = [[
            'nome' => 'cpf_cnpj',
            'tipo' => 'string',
            'obrigatorio' => true,
            'descricao' => $this->aceita('PJ') && $this->aceita('PF')
                ? 'CPF (11 dígitos) ou CNPJ (14 dígitos) da pessoa certificada. Com ou sem máscara.'
                : ($this->aceita('PJ') ? 'CNPJ (14 dígitos) da empresa certificada. Com ou sem máscara.' : 'CPF (11 dígitos) da pessoa certificada. Com ou sem máscara.'),
            'exemplo' => $this->aceita('PJ') ? '12345678000195' : '12345678909',
        ]];

        if (! $this->aceita('PF')) {
            return $this->comDocumentoOficial(array_merge($parametros, $this->parametrosDaReceita()));
        }

        $requisitos = $this->requisitosPf();
        $parametros[] = [
            'nome' => 'nome',
            'tipo' => 'string',
            'obrigatorio' => false,
            'obrigatorio_pf' => in_array('nome', $requisitos, true),
            'descricao' => 'Nome completo, como consta no documento. Vai impresso na certidão.'
                .(in_array('nome', $requisitos, true) ? ' **Obrigatório quando `cpf_cnpj` é um CPF**: sem ele a chamada é recusada com `422`, sem cobrança.' : '')
                .' Para CNPJ, usamos a razão social da Receita Federal.',
            'exemplo' => 'MARIA DE SOUZA LIMA',
        ];

        foreach (array_diff($requisitos, ['nome']) as $campo) {
            $parametros[] = $this->parametroPf($campo, ' **Obrigatório quando `cpf_cnpj` é um CPF.**');
        }

        foreach ($this->alternativas() as $grupo) {
            $outros = array_merge(...array_values(array_filter($this->alternativas(), fn ($g) => $g !== $grupo)));
            foreach ($grupo as $campo) {
                if (collect($parametros)->contains('nome', $campo)) {
                    continue;
                }
                $parametros[] = $this->parametroPf($campo, ' Para CPF, informe este **ou** '
                    .implode(' e ', array_map(fn ($c) => "`{$c}`", $outros)).'.');
            }
        }

        return $this->comDocumentoOficial(array_merge($parametros, $this->parametrosDaReceita()));
    }

    public function camposResposta(): array
    {
        $campos = [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Negativa`, `Positiva`, `Em andamento` ou `Indeterminada` conforme o desfecho da consulta.'],
            // Anulável: o normalizado do TRF3 e do TRF6 traz só `status` (prova de 22/11/2026).
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` somente quando a certidão emitida é negativa; `false` quando positiva ou em análise. Alguns tribunais só declaram o `status`: aí vem `null`, e quem decide é o `status`.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código de autenticação impresso no PDF, para conferência no portal do tribunal.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Data de emissão, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada pelo tribunal, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e para laudo, quando o tribunal a fornece.', 'nulo' => true],
        ];

        return $this->comDocumentoUrl(array_merge($campos, $this->linha()->campos));
    }

    public function exemploRequisicao(): array
    {
        if ($this->aceita('PJ')) {
            return ['cpf_cnpj' => '12345678000195'];
        }

        $exemplo = ['cpf_cnpj' => '12345678909', 'nome' => 'MARIA DE SOUZA LIMA'];
        foreach (array_diff($this->requisitosPf(), ['nome']) as $campo) {
            $exemplo[$campo] = self::CAMPOS_PF[$campo]['exemplo'] ?? '';
        }

        return $exemplo;
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'nada_consta' => true,
            'certidao_codigo' => 'A1B2C3D4E5',
            'emissao_data' => '2026-11-22',
            'data_validade' => '2026-12-22',
            'mensagem' => 'Certidão negativa emitida.',
        ];
    }

    public function notas(): array
    {
        $notas = [];

        if ($this->fonte() instanceof FonteDuasEtapas) {
            $notas[] = [
                'titulo' => 'O tribunal analisa o pedido',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Esta certidão sai em duas etapas: a chamada protocola o pedido no tribunal e a resposta vem '
                        .'`Em andamento`. O documento sai quando o tribunal libera, o que pode levar dias úteis.',
                    'Acompanhe por GET no protocolo ou pelo webhook de conclusão. Não reenvie: cada POST abre um '
                        .'pedido novo no tribunal, e pedido protocolado não tem desfazer.',
                ],
            ];
        } elseif ($this->fonte() instanceof FonteEntregaEmail) {
            // CJF: o pedido é protocolado na hora e o PDF chega à caixa de sistema (~6 h medidas).
            $notas[] = [
                'titulo' => 'O PDF chega horas depois',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O tribunal recebe o pedido na hora e envia a certidão por e-mail, em algumas horas. A resposta '
                        .'vem `Em andamento` e fecha quando o PDF chega.',
                    'Acompanhe por GET no protocolo ou pelo webhook de conclusão. Não reenvie: cada POST abre um '
                        .'pedido novo no tribunal.',
                ],
            ];
        }

        foreach ((array) ($this->daChave('advocacia.catalogo_fontes', true)['especificidades'] ?? []) as $item) {
            if (! isset($item['rotulo'], $item['texto']) || $item['rotulo'] === '2 etapas') {
                continue;
            }
            $notas[] = [
                'titulo' => $this->limpo((string) $item['rotulo']),
                'nivel' => (int) ($item['peso'] ?? 0) >= 4 ? 'atencao' : 'info',
                'paragrafos' => [$this->limpo((string) $item['texto'])],
            ];
        }

        $selo = $this->fontes->seloDadosReceita((string) $this->chaveFonte(), $this->fonte())
            ?? $this->fontes->seloDadosReceita($this->chaveComercial());
        if ($selo !== null) {
            $notas[] = ['titulo' => $this->limpo($selo['rotulo']), 'nivel' => 'info', 'paragrafos' => [$this->limpo($selo['texto'])]];
        }

        return array_merge($notas, $this->linha()->notas);
    }

    private function fonte(): ?Fonte
    {
        return app(FonteRegistry::class)->get((string) $this->chaveFonte());
    }

    private function aceita(string $tipoPessoa): bool
    {
        return in_array($tipoPessoa, (array) $this->fonte()?->aceitaPessoa(), true);
    }

    /**
     * A chave VENDIDA desta direta, que é a dos mapas da tela. Primeiro pelo mapa do roteador
     * (`certidao_tjsp_direta` → `certidao_tjsp`); sem entrada nele, tirando o
     * sufixo (`certidao_tjsp_civel_direta` → `certidao_tjsp_civel`).
     */
    private function chaveComercial(): string
    {
        $chave = (string) $this->chaveFonte();
        $vendida = array_search($chave, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return is_string($vendida) ? $vendida : (string) preg_replace('/_direta$/', '', $chave);
    }

    /** Valor de `{$mapa}.{chave}`, caindo na chave comercial quando a da linha não tem entrada. */
    private function daChave(string $mapa, bool $array = false): mixed
    {
        foreach (array_unique([(string) $this->chaveFonte(), $this->chaveComercial()]) as $chave) {
            $valor = config("{$mapa}.{$chave}");
            if ($valor !== null) {
                return $valor;
            }
        }

        return $array ? [] : null;
    }

    private function descricaoDoCatalogo(): string
    {
        return $this->limpo((string) ($this->daChave('advocacia.catalogo_fontes', true)['descricao'] ?? ''));
    }

    /** @return list<string> */
    private function requisitosPf(): array
    {
        return array_values((array) ($this->daChave('advocacia.requisitos_pf') ?? []));
    }

    /** @return list<list<string>> */
    private function alternativas(): array
    {
        return array_values(array_map('array_values', (array) ($this->daChave('advocacia.requisitos_pf_alternativos') ?? [])));
    }

    /** @return array<string, mixed> */
    private function parametroPf(string $campo, string $sufixo): array
    {
        $campoPf = self::CAMPOS_PF[$campo] ?? ['tipo' => 'string', 'descricao' => "Campo `{$campo}` exigido pela origem.", 'exemplo' => ''];

        return [
            'nome' => $campo,
            'tipo' => $campoPf['tipo'],
            'obrigatorio' => false,
            'descricao' => $campoPf['descricao'].$sufixo,
            'exemplo' => $campoPf['exemplo'],
        ];
    }

    /**
     * Município e endereço que a fonte lê do cadastro da Receita no CNPJ. Para CPF não há cadastro a
     * ler, então quem chama informa; sem fonte de PF não há o que publicar.
     *
     * @return list<array<string, mixed>>
     */
    private function parametrosDaReceita(): array
    {
        if (! $this->aceita('PF')) {
            return [];
        }

        $grupos = (array) ($this->daChave('dados_receita.fontes') ?? []);
        $receita = ' Para CNPJ, em branco usamos o da sede na Receita Federal. **Obrigatório quando `cpf_cnpj` é um CPF.**';
        $parametros = [];

        if (in_array('endereco', $grupos, true)) {
            $parametros[] = ['nome' => 'logradouro', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Logradouro do endereço da pessoa.'.$receita, 'exemplo' => 'Rua das Flores'];
            $parametros[] = ['nome' => 'numero_endereco', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Número do endereço.'.$receita, 'exemplo' => '120'];
        } elseif (in_array('municipio', $grupos, true)) {
            $parametros[] = ['nome' => 'municipio', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Município de domicílio da pessoa, que define onde a certidão é pesquisada.'.$receita, 'exemplo' => 'Salvador'];
        } elseif (in_array('municipio', $this->linha()->parametros, true)) {
            // Só PF, sem cadastro da Receita a ler: a linha declara (TJBA imprime o endereço).
            $parametros[] = ['nome' => 'municipio', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Município de domicílio da pessoa, impresso na certidão como endereço. **Obrigatório**: sem ele a origem recusa, sem cobrança.', 'exemplo' => 'Salvador'];
            $parametros[] = ['nome' => 'uf', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'UF do município, sigla. Opcional, vai junto do município no endereço.', 'exemplo' => 'BA'];
        }

        if (in_array('uf', $this->linha()->parametros, true) && ! collect($parametros)->contains('nome', 'uf')) {
            // TJRJ: a comarca sai de município + UF, e a UF da sede (outro estado) a tornaria impossível.
            $parametros[] = ['nome' => 'uf', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'UF do município informado, sigla. Envie junto de `municipio` quando ele não for da UF da sede.', 'exemplo' => 'RJ'];
        }

        return $parametros;
    }

    /** Texto da tela publicado na API: sem emoji de semáforo e sem travessão. */
    private function limpo(string $texto): string
    {
        $texto = preg_replace('/[\x{1F534}\x{1F7E0}-\x{1F7EB}\x{26A0}\x{2705}\x{274C}]\x{FE0F}?\s*/u', '', $texto) ?? $texto;

        return trim(ConversaAssistente::semTravessao($texto));
    }
}
