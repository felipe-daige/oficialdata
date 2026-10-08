<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Inpi\PepiParser;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * INPI — marcas por CPF/CNPJ do titular, direto da busca pública do pePI, no lugar da revenda
 * InfoSimples (`inpi/marcas-titular`, R$ 0,15 por chamada). É a MESMA página que a revenda raspa.
 *
 * Família CETESB/SIAM: pública, gratuita, sem captcha. A única cerimônia é o login ANÔNIMO (o botão
 * "Continuar" sem usuário), que abre a sessão onde a busca e a paginação moram — daí o jar de
 * cookies por consulta. `price: 0.0`. Contrato: `docs/provedores/inpi/inpi-marcas-titular.md`.
 *
 *  1. `GET /servlet/LoginController?action=login` — sessão anônima.
 *  2. `POST /servlet/MarcasServletController` (`Action=searchNome`, `tipoPesquisa=BY_CNPJ_NOME`) —
 *     os TITULARES com o documento. Casamento EXATO (medido: CNPJ truncado não acha nada).
 *  3. `GET ...?Action=searchMarca&tipoPesquisa=BY_CNPJ_NOME&pos=0` — a 1ª página de processos.
 *
 * 🔴 **Vários titulares, UMA lista.** O CNPJ da Petrobras abre dois titulares ("PETROBRAS" e
 * "PETROBRÁS"), mas `pos=0` e `pos=1` devolvem a MESMA relação — 1.022 processos, os mesmos
 * números, na mesma ordem (medido em 2026-09-30). A lista é do DOCUMENTO; o `pos` só escolhe o
 * rótulo. Abrir cada titular e somar DOBRAVA o acervo (a 1ª versão anunciou 2.044). Por isso só
 * `pos=0` é aberto, e os nomes vão em `titulares` como informação.
 *
 * Saída no formato do `data[0]` da revenda (`processos`, `processos_total`, `total_paginas`,
 * `pagina_atual`), então a `InpiMarcasTitularFonte` normaliza sem ramo novo.
 */
class InpiPepiProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(private PepiParser $parser = new PepiParser) {}

    public function nome(): string
    {
        return 'inpi_pepi';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, documento?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? '')) ?? '';

        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta ao INPI não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.inpi_pepi.base_url'), '/');
        $jar = new CookieJar;

        try {
            $this->cliente($base, $jar)->get("{$base}/servlet/LoginController", ['action' => 'login']);

            $urlBusca = "{$base}/servlet/MarcasServletController";
            $corpo = [
                'cpf_cgc_numINPI' => $documento,
                'nomeTitular' => '',
                'registerPerPage' => '20',
                'botao' => ' pesquisar  ',
                'Action' => 'searchNome',
                'precisao' => 'aproximacao',
                'tipoPesquisa' => 'BY_CNPJ_NOME',
            ];
            $busca = $this->cliente($base, $jar)->asForm()->post($urlBusca, $corpo);
        } catch (\Throwable $e) {
            return $this->falha('O INPI não respondeu: '.$e->getMessage());
        }

        $titulares = $busca->status() === 200 ? $this->parser->titulares($this->parser->decodificar($busca->body())) : null;

        if ($titulares === null) {
            return $this->falha('O INPI respondeu a busca por titular num formato não reconhecido.');
        }

        if ($titulares === []) {
            $this->coletarPagina('Busca de titular sem resultado', 'POST', $urlBusca, $corpo, $busca);
            $mensagem = 'Nenhum titular com este documento foi encontrado na base de marcas do INPI.';

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem), $mensagem,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        $this->coletarPagina('Titulares com o documento', 'POST', $urlBusca, $corpo, $busca, principal: false);

        $query = ['Action' => 'searchMarca', 'tipoPesquisa' => 'BY_CNPJ_NOME', 'pos' => (string) $titulares[0]['pos']];

        try {
            $tela = $this->cliente($base, $jar)->get($urlBusca, $query);
        } catch (\Throwable $e) {
            return $this->falha('O INPI não abriu os processos do titular: '.$e->getMessage());
        }

        $pagina = $tela->status() === 200 ? $this->parser->processos($this->parser->decodificar($tela->body())) : null;

        if ($pagina === null) {
            return $this->falha('O INPI respondeu os processos do titular num formato não reconhecido.');
        }

        $this->coletarPagina('Marcas do titular', 'GET', $urlBusca, $query, $tela);

        $data = [
            'processos' => $pagina['processos'],
            'processos_total' => $pagina['total'],
            'pagina_atual' => $pagina['pagina_atual'],
            'total_paginas' => $pagina['total_paginas'],
            'titulares' => array_column($titulares, 'nome'),
        ];

        return new RespostaProvider('sucesso', 200, $this->envelope(200, [$data]),
            billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente(string $base, CookieJar $jar)
    {
        return Http::timeout((int) config('consultas.providers.inpi_pepi.timeout', 40))
            ->withOptions(['cookies' => $jar])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => "{$base}/jsp/marcas/Pesquisa_titular.jsp",
            ]);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }
}
