<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\ListasPublicas\BuscaListasPublicas;

/**
 * OFAC, ONU, União Europeia, Reino Unido, PEP da CGU, ICIJ Offshore Leaks e lista suja do MTE lidas
 * das listas carregadas no banco `rfb`.
 *
 * Como o `pgfn_dados_abertos`: não sai da máquina (`billable: false`, `price: 0.0`) e entra no
 * `ProviderResolver` para herdar job, progresso, estorno, trilha e saúde.
 *
 * 🔴 **Devolve o MESMO envelope da InfoSimples** de cada slug, para as fontes (`OfacSancoesFonte`,
 * `OnuSancoesFonte`, `IcijOffshoreLeaksFonte`, `SitTrabalhoEscravoFonte`) seguirem intactas e a
 * troca ser reversível por `.env`. Nenhum resultado é `nao_encontrado` (o `612` da revenda), que a
 * fonte de lista lê como Negativa. A diferença honesta: aqui não há comprovante de tela; vai o
 * endereço da origem em `site_origem`. PEP, União Europeia e Reino Unido nunca tiveram revenda: usam o
 * mesmo formato por conveniência.
 */
class ListasPublicasProvider implements ConsultaProvider
{
    public const NOME = 'listas_publicas';

    public const LISTA_POR_SLUG = [
        'ofac/sancoes' => 'ofac',
        'onu/sancoes' => 'onu',
        'icij/offshore-leaks' => 'icij',
        'sit/trabalho-escravo' => 'mte_escravo',
        'cgu/pep' => 'pep',
        'ue/sancoes' => 'ue',
        'uk/sancoes' => 'uk',
    ];

    private const ROTULOS = [
        'ofac' => 'lista da OFAC',
        'onu' => 'lista da ONU',
        'icij' => 'base Offshore Leaks',
        'mte_escravo' => 'cadastro de empregadores do MTE',
        'pep' => 'lista de pessoas expostas politicamente da CGU',
        'ue' => 'lista da União Europeia',
        'uk' => 'lista do Reino Unido',
    ];

    public function __construct(private readonly BuscaListasPublicas $busca) {}

    public function nome(): string
    {
        return self::NOME;
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $lista = self::LISTA_POR_SLUG[$slug] ?? null;

        if ($lista === null) {
            return new RespostaProvider('fatal', 400, [], "Slug sem lista pública: {$slug}.", billable: false, price: 0.0);
        }

        if (! $this->busca->disponivel($lista)) {
            return new RespostaProvider('retry', 503, [], 'A '.self::ROTULOS[$lista].' ainda não foi carregada na base local.', billable: false, price: 0.0);
        }

        return match ($lista) {
            'mte_escravo' => $this->porDocumento($params),
            'pep' => $this->porCpfMascarado((string) ($params['cpf'] ?? ''), (string) ($params['nome'] ?? '')),
            default => $this->porNome($lista, (string) ($params['query'] ?? '')),
        };
    }

    /** PEP: CPF e nome juntos. A competência vai nos dois desfechos, porque a lista é mensal. */
    private function porCpfMascarado(string $cpf, string $nome): RespostaProvider
    {
        if (strlen((string) preg_replace('/\D/', '', $cpf)) !== 11 || trim($nome) === '') {
            return new RespostaProvider('erro_participante', 422, [], 'CPF e nome completo são obrigatórios.', billable: false, price: 0.0);
        }

        $achados = $this->busca->porCpfMascarado('pep', $cpf, $nome);
        $competencia = $this->busca->versao('pep');

        if ($achados === []) {
            return $this->nadaConsta('pep', ['competencia' => $competencia]);
        }

        return new RespostaProvider('sucesso', 200, ['code' => 200, 'data' => [[
            'count' => count($achados),
            'resultados' => array_map(fn (array $a) => $a['dados'] + ['search_score' => $a['score']], $achados),
            'competencia' => $competencia,
            'site_origem' => (string) config('listas_publicas.sites.pep'),
        ]]], billable: false, price: 0.0);
    }

    private function porDocumento(array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? ''));

        if (! in_array(strlen($documento), [11, 14], true)) {
            return new RespostaProvider('erro_participante', 422, [], 'Documento inválido: informe CPF (11) ou CNPJ (14).', billable: false, price: 0.0);
        }

        $registros = $this->busca->porDocumento('mte_escravo', $documento);

        if ($registros === []) {
            return $this->nadaConsta('mte_escravo');
        }

        return new RespostaProvider('sucesso', 200, [
            'code' => 200,
            'data' => $registros,
            'data_count' => count($registros),
        ], billable: false, price: 0.0);
    }

    private function porNome(string $lista, string $query): RespostaProvider
    {
        if (trim($query) === '') {
            return new RespostaProvider('erro_participante', 422, [], 'Nome completo ou razão social é obrigatório.', billable: false, price: 0.0);
        }

        $achados = $this->busca->porNome($lista, $query);
        // União Europeia e Reino Unido dizem a data da lista nos dois desfechos.
        $dataDaLista = in_array($lista, ['ue', 'uk'], true) ? ['versao' => $this->busca->versao($lista)] : [];

        if ($achados === []) {
            return $this->nadaConsta($lista, $dataDaLista);
        }

        $site = (string) config("listas_publicas.sites.{$lista}");

        $data = match ($lista) {
            'ofac' => [
                'resultados' => array_map(fn (array $a) => array_merge($a['dados'], [
                    // Casou pelo apelido: o nome principal fica, com o "a.k.a." que explica o achado.
                    'name' => isset($a['dados']['alias']) && $a['nome_casado'] === $a['dados']['alias']
                        ? $a['dados']['name'].' (a.k.a. '.$a['dados']['alias'].')'
                        : $a['dados']['name'],
                    'score' => $a['score'],
                ]), $achados),
                'site_origem' => $site,
            ],
            'onu' => [
                'count' => count($achados),
                'resultados' => array_map(fn (array $a) => $a['dados'] + ['search_score' => $a['score']], $achados),
                'site_origem' => $site,
            ],
            'ue', 'uk' => [
                'count' => count($achados),
                'resultados' => array_map(fn (array $a) => $a['dados']
                    // Casou por outro nome do registro: mostra qual, para a pessoa conferir.
                    + ($a['nome_casado'] !== $a['dados']['nome_principal'] ? ['nome_casado' => $a['nome_casado']] : [])
                    + ['search_score' => $a['score']], $achados),
                'site_origem' => $site,
                ...$dataDaLista,
            ],
            'icij' => [
                'entidades' => array_map(fn (array $a) => $a['dados'], $achados),
                'entidades_count' => count($achados),
                'site_origem' => $site,
            ],
        };

        return new RespostaProvider('sucesso', 200, ['code' => 200, 'data' => [$data]], billable: false, price: 0.0);
    }

    /** @param  array<string,mixed>  $extras  o que a fonte precisa além do envelope comum */
    private function nadaConsta(string $lista, array $extras = []): RespostaProvider
    {
        $mensagem = 'Nenhuma correspondência na '.self::ROTULOS[$lista].' (base local).';

        return new RespostaProvider('nao_encontrado', 200, [
            'code' => 612,
            'code_message' => $mensagem,
            'data' => [],
            'site_origem' => (string) config("listas_publicas.sites.{$lista}"),
            ...$extras,
        ], $mensagem, billable: false, price: 0.0);
    }
}
