<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\Siam\ProcessoParser;
use App\Support\Documento;
use Illuminate\Support\Facades\Http;

/**
 * SIAM/MG — processos ambientais de Minas Gerais (SEMAD · FEAM · IEF · IGAM).
 *
 * Gêmeo do `CetesbProvider`: origem pública gratuita, sem token, sem login, sem captcha e sem WAF,
 * respondendo a HTTP direto. `billable: false` e `price: 0.0` são declaração, não omissão. O HTML
 * nunca sai daqui — quem entrega o `raw` já entrega ESTRUTURA, montada pelo `ProcessoParser`.
 * Contrato e medições: `docs/provedores/semad-mg/siam-mg.md`.
 *
 * 🔴 **São DUAS perguntas, não uma.** O mesmo documento pode aparecer no SIAM em dois papéis, e
 * eles retornam conjuntos DIFERENTES (medido: VALE devolve 44 processos como empreendedor e 50
 * como empreendimento):
 *   1. **Empreendedor** — quem responde pelo empreendimento. `POST index.jsp` com `cpf_cnpj`
 *      devolve a relação de empreendedores, e cada um abre a etapa 2 pelo `cod_empreendedor`.
 *   2. **Empreendimento** — a unidade licenciada em si. `cpf_cnpj_emp` **pula a etapa 1**: o JSP
 *      responde `302` direto para a tela de processos, então aqui vamos direto ao destino.
 * Consultar só o primeiro entregaria menos do que a origem tem, numa fonte que existe para
 * responder "o que este CNPJ tem no ambiental de Minas".
 *
 * 🔴 **A origem casa documento por SUBSTRING, não por igualdade** — medido: `359251000015`
 * (truncado) devolve o mesmo empreendedor que o CNPJ inteiro da VALE, e `11111111111` traz de
 * quebra um cadastro de 14 dígitos. Por isso o caminho 1 filtra por documento EXATO antes de abrir
 * a etapa 2: atribuir ao alvo o processo ambiental de um terceiro é pior do que não achar nada.
 */
class SiamProvider implements ConsultaProvider
{
    // A tela É o comprovante nesta origem: guardamos o HTML de cada requisição, com URL, params e
    // SHA-256, para o PDF poder dizer de onde o dado veio e mostrar a página como ela aparece.
    use ColetaPaginasDaOrigem;

    public function __construct(private ProcessoParser $parser = new ProcessoParser) {}

    public function nome(): string
    {
        return 'siam';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $base = rtrim((string) config('consultas.providers.siam.base_url'), '/');
        $timeout = (int) config('consultas.providers.siam.timeout', 45);

        $empreendedor = $this->comoEmpreendedor($base, $timeout, $documento);

        // Fôlego entre os dois caminhos. Não é só educação: em rajada o portal devolve página
        // truncada — medido, com os DOIS caminhos falhando na mesma execução e voltando `retry`
        // numa consulta que, refeita segundos depois, trouxe 54 processos.
        $this->respirar();

        $empreendimento = $this->comoEmpreendimento($base, $timeout, $documento);

        // Nenhum dos dois caminhos foi RECONHECIDO: pode ser layout novo, portal fora do ar ou
        // erro de rede. O que não pode é virar "nada consta" — seria afirmar ausência de processo
        // ambiental com base em página que não sabemos ler.
        if (! $empreendedor['reconhecido'] && ! $empreendimento['reconhecido']) {
            return $this->falha(
                'retry',
                max($empreendedor['status'], $empreendimento['status']) ?: 200,
                'O SIAM/MG não respondeu num formato reconhecido.',
            );
        }

        $raw = [
            'documento' => $documento,
            'empreendedores' => $empreendedor['empreendedores'],
            'total_empreendedores' => count($empreendedor['empreendedores']),
            'processos_como_empreendimento' => $empreendimento['processos'],
            // Homônimo de documento que o LIKE da origem trouxe junto e o filtro exato descartou.
            // Sai no `raw` porque é a diferença entre "não achei" e "achei de outra pessoa".
            'descartados_por_documento' => $empreendedor['descartados'],
            'caminho_empreendedor_indisponivel' => ! $empreendedor['reconhecido'],
            'caminho_empreendimento_indisponivel' => ! $empreendimento['reconhecido'],
        ];

        $achou = $raw['empreendedores'] !== [] || $raw['processos_como_empreendimento'] !== [];

        if (! $achou && (! $empreendedor['reconhecido'] || ! $empreendimento['reconhecido'])) {
            return $this->falha('retry', 200, 'O SIAM/MG não confirmou os dois caminhos; ausência de processos não comprovada.');
        }

        return $achou
            ? new RespostaProvider('sucesso', 200, $raw, billable: false, price: 0.0, paginas: $this->paginasColetadas())
            : new RespostaProvider(
                'nao_encontrado',
                200,
                $raw,
                'Nenhum processo ambiental deste documento consta no SIAM/MG.',
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
            );
    }

    /**
     * Caminho 1 — o documento como EMPREENDEDOR: etapa 1 lista os cadastros, etapa 2 traz os
     * processos de cada um.
     *
     * @return array{reconhecido: bool, status: int, empreendedores: list<array<string, mixed>>, descartados: int}
     */
    private function comoEmpreendedor(string $base, int $timeout, string $documento): array
    {
        $corpo = [
            // 🔴 `act=PESQ` é o GATILHO da busca. Sem ele o JSP re-renderiza o formulário
            // e devolve `200` — parece sucesso e não pesquisou nada.
            'act' => 'PESQ',
            'validate' => '1',
            'pageheader' => 'null',
            // ⚠️ `cpf_cnpj` é o EMPREENDEDOR; `cpf_cnpj_emp` (com `_emp` de
            // *empreendimento*, não de *empresa*) é o outro caminho. Trocá-los pesquisa a
            // coisa errada e devolve `200` com o conjunto errado.
            'cpf_cnpj' => $documento,
            'cpf_cnpj_emp' => '',
            'nome_empreendedor' => '',
            'nome_empreendimento' => '',
            'tipo_pesquisa' => '',
            'num_fob' => '', 'ano_fob' => '',
            'num_pt' => '', 'ano_pt' => '',
            'num_apefoutorga' => '', 'ano_apefoutorga' => '',
            'cod_outros_municipios' => '',
            'cod_atividades' => '',
        ];

        try {
            $lista = Http::timeout($timeout)
                ->withHeaders($this->cabecalhos($base))
                ->asForm()
                ->post("{$base}/index.jsp", $corpo);
        } catch (\Throwable) {
            return ['reconhecido' => false, 'status' => 0, 'empreendedores' => [], 'descartados' => 0];
        }

        // A etapa 1 é o ECO da pergunta (formulário + relação de cadastros), não o resultado.
        $this->coletarPagina('Pesquisa por empreendedor', 'POST', "{$base}/index.jsp", $corpo, $lista, principal: false);

        if ($lista->status() !== 200 || $this->parser->totalRegistros($lista->body()) === null) {
            return ['reconhecido' => false, 'status' => $lista->status(), 'empreendedores' => [], 'descartados' => 0];
        }

        $todos = $this->parser->empreendedores($lista->body());
        $meus = array_values(array_filter($todos, fn (array $e) => $this->mesmoDocumento($e['documento'], $documento)));

        return [
            'reconhecido' => true,
            'status' => 200,
            'empreendedores' => $this->comProcessos($base, $timeout, $meus),
            'descartados' => count($todos) - count($meus),
        ];
    }

    /**
     * Caminho 2 — o documento como EMPREENDIMENTO. O `POST` com `cpf_cnpj_emp` só redireciona para
     * cá, então a chamada vai direto ao destino: uma requisição em vez de duas.
     *
     * @return array{reconhecido: bool, status: int, processos: list<array<string, mixed>>}
     */
    private function comoEmpreendimento(string $base, int $timeout, string $documento): array
    {
        $query = ['pageheader' => 'null', 'cpf_cnpj_emp' => $documento];

        try {
            $tela = Http::timeout($timeout)
                ->withHeaders($this->cabecalhos($base))
                ->get("{$base}/processo_emprto_emprdor.jsp", $query);
        } catch (\Throwable) {
            return ['reconhecido' => false, 'status' => 0, 'processos' => []];
        }

        $this->coletarPagina(
            'Processos do documento como empreendimento',
            'GET',
            "{$base}/processo_emprto_emprdor.jsp",
            $query,
            $tela,
        );

        if ($tela->status() !== 200 || $this->parser->totalRegistros($tela->body()) === null) {
            return ['reconhecido' => false, 'status' => $tela->status(), 'processos' => []];
        }

        return ['reconhecido' => true, 'status' => 200, 'processos' => $this->parser->processos($tela->body())];
    }

    /**
     * Abre a etapa 2 dos primeiros `max_empreendedores`. A relação de empreendedores sai INTEIRA de
     * qualquer jeito; o teto corta só o detalhamento, e quem passou dele fica MARCADO — o resultado
     * nunca insinua que o cadastro não tem processo só porque não foi aberto.
     *
     * @param  list<array<string, string>>  $empreendedores
     * @return list<array<string, mixed>>
     */
    private function comProcessos(string $base, int $timeout, array $empreendedores): array
    {
        $teto = max(0, (int) config('consultas.providers.siam.max_empreendedores', 6));

        foreach ($empreendedores as $i => $empreendedor) {
            if ($i >= $teto) {
                $empreendedores[$i]['processos_omitidos'] = true;

                continue;
            }

            if ($i > 0) {
                $this->respirar();
            }

            $query = [
                'pageheader' => 'null',
                // `cod_empreendedor` é a chave real; o resto é eco de rotulagem da etapa 1.
                'cod_empreendedor' => $empreendedor['cod_empreendedor'],
                'nome_empreendedor' => $empreendedor['nome'],
                'cpf_cnpj_emprdor' => $empreendedor['documento'],
                'nom_municipio' => $empreendedor['municipio'],
            ];

            try {
                $tela = Http::timeout($timeout)
                    ->withHeaders($this->cabecalhos($base))
                    ->get("{$base}/processo_emprto_emprdor.jsp", $query);
            } catch (\Throwable) {
                // Etapa 2 que não abre não derruba a consulta: o cadastro EXISTE — a etapa 1 já
                // provou — e some do detalhamento, não da relação.
                $empreendedores[$i]['processos_indisponiveis'] = true;

                continue;
            }

            $this->coletarPagina(
                'Processos de '.trim((string) ($empreendedor['nome'] ?? '')),
                'GET',
                "{$base}/processo_emprto_emprdor.jsp",
                $query,
                $tela,
            );

            if ($tela->status() !== 200 || $this->parser->totalRegistros($tela->body()) === null) {
                $empreendedores[$i]['processos_indisponiveis'] = true;

                continue;
            }

            $empreendedores[$i]['processos'] = $this->parser->processos($tela->body());
        }

        return array_values($empreendedores);
    }

    /** Pausa entre requisições ao mesmo servidor público. */
    private function respirar(): void
    {
        $pausa = max(0, (int) config('consultas.providers.siam.pausa_ms', 350)) * 1000;

        if ($pausa > 0) {
            usleep($pausa);
        }
    }

    /**
     * Igualdade de documento tolerante a zero à esquerda: a base do SIAM guarda documento em campo
     * NUMÉRICO em parte dos cadastros (medido: `1111111111113`, com 13 dígitos). Comparar string
     * crua descartaria o CPF `0123...` cadastrado como `123...`. Zeros à esquerda são a ÚNICA
     * folga — o resto tem de bater dígito a dígito.
     */
    private function mesmoDocumento(string $cadastro, string $procurado): bool
    {
        return $cadastro !== '' && ltrim($cadastro, '0') === ltrim($procurado, '0');
    }

    /**
     * `Referer` e `User-Agent` de navegador. Não é disfarce: portal legado costuma devolver o
     * formulário vazio para requisição sem referer, e o SIAM é JSP da mesma safra do ASP da CETESB.
     *
     * @return array<string, string>
     */
    private function cabecalhos(string $base): array
    {
        return [
            'User-Agent' => (string) config(
                'consultas.providers.siam.user_agent',
                'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            ),
            'Referer' => "{$base}/index.jsp",
            'Accept' => 'text/html,application/xhtml+xml',
        ];
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0);
    }
}
