<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Cetesb\LicenciamentoParser;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use Illuminate\Support\Facades\Http;

/**
 * CETESB — licenciamento ambiental do estado de São Paulo.
 *
 * Gêmeo do `MinhaReceitaProvider` na forma (origem gratuita, `billable: false`) e oposto dele no
 * conteúdo: em vez de JSON, ASP dos anos 2000. O HTML nunca sai daqui — quem entrega o `raw` já
 * entrega ESTRUTURA, montada pelo `LicenciamentoParser`, para a `Fonte` normalizar sem saber que
 * do outro lado existe uma tabela com `<font>` aninhado.
 *
 * São duas telas encadeadas (contrato medido em `docs/provedores/cetesb/cetesb.md`):
 *   1. `POST processo_resultado.asp` com `cgc` → a relação de unidades do documento;
 *   2. `GET processo_resultado2.asp?nmuncp&nseqnc&cgc` → cadastro e solicitações de UMA unidade.
 *
 * 🔴 **Ausência de unidade NÃO é falha.** A CETESB responde `200` com "Nenhuma Ocorrência
 * Encontrada", e essa é a negativa legítima (`nao_encontrado`). O que não pode acontecer é o
 * inverso: página que mudou de layout e não casa em NENHUM dos dois lados vira `retry`, nunca
 * "nada consta" — inventar negativa numa fonte ambiental é o mesmo erro do `certidao_tcu`
 * (docs/provedores/infosimples/README.md §5.8), só que sem cobrança para doer e avisar.
 */
class CetesbProvider implements ConsultaProvider
{
    // A tela É o comprovante nesta origem (o ASP não emite documento nenhum): guardamos o HTML de
    // cada requisição com URL, params e SHA-256, para o PDF dizer de onde o dado veio.
    use \App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;

    public function __construct(private LicenciamentoParser $parser = new LicenciamentoParser) {}

    public function nome(): string
    {
        return 'cetesb';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $base = rtrim((string) config('consultas.providers.cetesb.base_url'), '/');
        $timeout = (int) config('consultas.providers.cetesb.timeout', 45);

        $corpo = [
            'sd' => '',
            // A grafia do campo é `cgc`, herdada da época em que CNPJ se chamava CGC. O
            // formulário não separa PF de PJ — é o mesmo input para os dois.
            'cgc' => $documento,
            'razao' => '',
            'endereco' => '',
            'cep' => '',
            'Submit' => 'Consulte ...',
        ];

        $lista = Http::timeout($timeout)
            ->withHeaders($this->cabecalhos($base))
            ->asForm()
            ->post("{$base}/processo_resultado.asp", $corpo);

        $this->coletarPagina('Pesquisa por documento', 'POST', "{$base}/processo_resultado.asp", $corpo, $lista);

        if ($lista->status() >= 500) {
            return $this->falha('retry', $lista->status(), 'A CETESB não respondeu.');
        }

        // 202 é a assinatura do AWS WAF Bot Control, que guarda o RESTO do domínio. Se ele um dia
        // cobrir também esta tela, é aqui que aparece — e vira indisponibilidade, não negativa.
        if ($lista->status() !== 200) {
            return $this->falha('retry', $lista->status(), 'A CETESB recusou a consulta.');
        }

        $html = $lista->body();
        $unidades = $this->parser->unidades($html);

        if ($unidades === []) {
            return $this->parser->semOcorrencia($html)
                ? new RespostaProvider(
                    'nao_encontrado',
                    200,
                    ['documento' => $documento, 'unidades' => [], 'total_unidades' => 0],
                    'Nenhuma ocorrência encontrada no licenciamento da CETESB.',
                    billable: false,
                    price: 0.0,
                    paginas: $this->paginasColetadas(),
                )
                : $this->falha('retry', 200, 'A CETESB respondeu num formato não reconhecido.');
        }

        $raw = [
            'documento' => $documento,
            'total_unidades' => count($unidades),
            'unidades' => $this->comFichas($base, $timeout, $documento, $unidades),
        ];

        return new RespostaProvider(
            'sucesso',
            200,
            $raw,
            billable: false,
            price: 0.0,
            // Depois do `comFichas`: as fichas do nível 2 são páginas da origem como qualquer outra.
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * Abre a ficha (nível 2) das primeiras `max_unidades`. A relação sai INTEIRA de qualquer jeito;
     * o teto corta só o detalhamento, e quem passou do teto fica marcado — o resultado nunca
     * insinua que a unidade não tem processo só porque não foi aberta.
     *
     * @param  list<array<string, string>>  $unidades
     * @return list<array<string, mixed>>
     */
    private function comFichas(string $base, int $timeout, string $documento, array $unidades): array
    {
        $teto = max(0, (int) config('consultas.providers.cetesb.max_unidades', 12));
        $pausa = max(0, (int) config('consultas.providers.cetesb.pausa_ms', 350)) * 1000;

        foreach ($unidades as $i => $unidade) {
            if ($i >= $teto) {
                $unidades[$i]['ficha_omitida'] = true;

                continue;
            }

            if ($i > 0 && $pausa > 0) {
                usleep($pausa);
            }

            $query = [
                'nmuncp' => $unidade['municipio_codigo'],
                'nseqnc' => $unidade['sequencia'],
                'cgc' => $documento,
            ];

            try {
                $ficha = Http::timeout($timeout)
                    ->withHeaders($this->cabecalhos($base))
                    ->get("{$base}/processo_resultado2.asp", $query);
            } catch (\Throwable) {
                // Ficha que não abre não derruba a consulta: a unidade EXISTE — isso o nível 1 já
                // provou — e some do detalhamento, não da relação.
                $unidades[$i]['ficha_indisponivel'] = true;

                continue;
            }

            $this->coletarPagina(
                'Ficha da unidade '.trim((string) ($unidade['municipio'] ?? $unidade['sequencia'] ?? '')),
                'GET',
                "{$base}/processo_resultado2.asp",
                $query,
                $ficha,
            );

            if ($ficha->status() !== 200) {
                $unidades[$i]['ficha_indisponivel'] = true;

                continue;
            }

            $unidades[$i] += $this->parser->unidade($ficha->body());
        }

        return array_values($unidades);
    }

    /**
     * `Referer` e `User-Agent` de navegador. Não é disfarce: o ASP legado da CETESB devolve o
     * formulário vazio para requisição sem referer, e sem UA o WAF do domínio vizinho reage.
     *
     * @return array<string, string>
     */
    private function cabecalhos(string $base): array
    {
        return [
            'User-Agent' => (string) config(
                'consultas.providers.cetesb.user_agent',
                'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            ),
            'Referer' => "{$base}/processo_consulta.asp",
            'Accept' => 'text/html,application/xhtml+xml',
        ];
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0);
    }
}
