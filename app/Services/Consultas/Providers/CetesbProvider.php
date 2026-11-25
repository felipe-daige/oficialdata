<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * CETESB, licenciamento ambiental do estado de São Paulo, pela API pública do e-CETESB.
 *
 * Gêmeo do `MinhaReceitaProvider` na forma (origem gratuita, `billable: false`). Desde 24/11/2026
 * fala com o JSON da "Consulta pública de solicitações" do e-CETESB (Softplan); o ASP legado
 * (`processo_consulta.asp`) saiu do ar em 20/10/2026 e não tem casa nova conhecida. Contrato medido
 * em `docs/provedores/cetesb/cetesb.md`. Duas chamadas encadeadas:
 *   1. `GET {base}/?cnpj|cpf=&page=0&size=` → `Page` do Spring com as solicitações do interessado;
 *   2. `GET {base}/{id}` → agência, validade, empreendimento e documentos de UMA solicitação.
 *
 * 🔴 **A base começa em 07/03/2023.** O que veio antes (sistema SD legado) não está aqui; a Fonte
 * diz o recorte em todo resultado.
 *
 * 🔴 **Documento inválido também volta `200` com zero.** Por isso o DV é conferido ANTES de chamar:
 * zero de documento não validado seria "nada consta" inventado, o erro do `certidao_tcu`.
 *
 * 🔴 **Ausência de solicitação NÃO é falha** (`nao_encontrado`). Envelope fora do `Page` é layout
 * mudado e vira `retry`, nunca negativa.
 */
class CetesbProvider implements ConsultaProvider
{
    public const BASE_URL = 'https://e.cetesb.sp.gov.br/portal-servicos-backend/v1/public/requisitions';

    /** @var list<array<string, mixed>> */
    private array $paginas = [];

    public function nome(): string
    {
        return 'cetesb';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->paginas = [];

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! Documento::valido($documento)) {
            return $this->falha('erro_participante', 0, 'A consulta da CETESB precisa de um CNPJ ou CPF válido.');
        }

        $base = rtrim((string) config('consultas.providers.cetesb.base_url', self::BASE_URL), '/');
        $timeout = (int) config('consultas.providers.cetesb.timeout', 45);
        $teto = max(1, (int) config('consultas.providers.cetesb.max_lista', 200));

        // O formulário tem os dois campos; mandar CPF no `cnpj` volta zero, não erro.
        $filtro = Documento::ehCpf($documento) ? 'cpf' : 'cnpj';
        $query = [$filtro => $documento, 'page' => 0, 'size' => $teto];

        try {
            $lista = $this->get("{$base}/", $query, $timeout);
        } catch (\Throwable) {
            return $this->falha('retry', 0, 'A CETESB não respondeu.');
        }

        $this->coletar('Consulta pública de solicitações', "{$base}/", $query, $lista);

        if ($lista->status() >= 500) {
            return $this->falha('retry', $lista->status(), 'A CETESB não respondeu.');
        }

        if ($lista->status() !== 200) {
            return $this->falha('retry', $lista->status(), 'A CETESB recusou a consulta.');
        }

        $pagina = $lista->json();

        if (! is_array($pagina) || ! is_array($pagina['content'] ?? null) || ! is_int($pagina['totalElements'] ?? null)) {
            return $this->falha('retry', 200, 'A CETESB respondeu num formato não reconhecido.');
        }

        $itens = array_values(array_filter($pagina['content'], 'is_array'));
        $total = max((int) $pagina['totalElements'], count($itens));

        if ($total === 0) {
            return new RespostaProvider(
                'nao_encontrado',
                200,
                ['documento' => $documento, 'filtro' => $filtro, 'total_solicitacoes' => 0, 'solicitacoes' => []],
                'Nenhuma solicitação encontrada no licenciamento da CETESB.',
                billable: false,
                price: 0.0,
                paginas: $this->paginas,
                origemRespondeu: true,
            );
        }

        return new RespostaProvider(
            'sucesso',
            200,
            [
                'documento' => $documento,
                'filtro' => $filtro,
                'total_solicitacoes' => $total,
                'solicitacoes' => $this->comFichas($base, $timeout, $itens),
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginas,
            origemRespondeu: true,
        );
    }

    /**
     * Abre o detalhe das primeiras `max_fichas` solicitações. A relação sai INTEIRA de qualquer
     * jeito; o teto corta só o detalhamento, e quem passou dele fica marcado.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    private function comFichas(string $base, int $timeout, array $itens): array
    {
        $teto = max(0, (int) config('consultas.providers.cetesb.max_fichas', 12));
        $pausa = max(0, (int) config('consultas.providers.cetesb.pausa_ms', 350)) * 1000;

        foreach ($itens as $i => $item) {
            $id = (string) ($item['id'] ?? '');

            if ($i >= $teto || $id === '') {
                $itens[$i]['_ficha_omitida'] = true;

                continue;
            }

            if ($i > 0 && $pausa > 0) {
                usleep($pausa);
            }

            $url = "{$base}/".rawurlencode($id);

            try {
                $ficha = $this->get($url, [], $timeout);
            } catch (\Throwable) {
                // A solicitação EXISTE (a lista provou); some do detalhamento, não da relação.
                $itens[$i]['_ficha_indisponivel'] = true;

                continue;
            }

            $this->coletar('Solicitação '.$id, $url, [], $ficha);

            $detalhe = $ficha->status() === 200 ? $ficha->json() : null;

            if (! is_array($detalhe)) {
                $itens[$i]['_ficha_indisponivel'] = true;

                continue;
            }

            $itens[$i]['_ficha'] = $detalhe;
        }

        return array_values($itens);
    }

    private function get(string $url, array $query, int $timeout): Response
    {
        return Http::timeout($timeout)
            ->withHeaders([
                'User-Agent' => (string) config(
                    'consultas.providers.cetesb.user_agent',
                    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                ),
            ])
            ->acceptJson()
            ->get($url, $query);
    }

    /**
     * Evidência da origem: a API não tem tela, então o que se arquiva é o JSON cru, com URL,
     * params e SHA-256. `formato: json` impede o job de captura de fotografá-lo como "tela".
     */
    private function coletar(string $titulo, string $url, array $params, Response $resposta): void
    {
        $corpo = $resposta->body();
        $limite = max(0, (int) config('consultas.comprovantes.paginas_origem.max_bytes_pagina', 2_000_000));

        $this->paginas[] = [
            'titulo' => 'CETESB: '.$titulo,
            'principal' => true,
            'url' => $url,
            'metodo' => 'GET',
            'params' => array_map('strval', $params),
            'http' => $resposta->status(),
            'bytes' => strlen($corpo),
            'sha256' => hash('sha256', $corpo),
            'formato' => 'json',
            'corpo' => strlen($corpo) <= $limite ? $corpo : null,
        ];
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0, paginas: $this->paginas);
    }
}
