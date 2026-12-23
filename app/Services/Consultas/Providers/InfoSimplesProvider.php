<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\ClassificadorCodigo;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PausaProvedor;
use App\Support\Consultas\FontesRetiradas;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InfoSimplesProvider implements ConsultaProvider
{
    public function __construct(private ClassificadorCodigo $classificador) {}

    public function nome(): string
    {
        return 'infosimples';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (FontesRetiradas::contem(trim($slug, '/'))) {
            return new RespostaProvider('fatal', 0, [], 'Consulta retirada do catálogo.', billable: false, price: 0.0);
        }

        if (PausaProvedor::ativa($this->nome())) {
            return PausaProvedor::recusa();
        }

        // GUARD DE TESTE: bloqueia (sem chamar/cobrar) CPF/CNPJ fora da allowlist do respectivo
        // tipo quando ela está configurada. Protege o saldo durante os testes pagos.
        if (! $this->documentoPermitido($params)) {
            return new RespostaProvider(
                'nao_aplicavel', 0, [],
                'Modo teste InfoSimples: documento fora da allowlist, não consultado (sem cobrança).'
            );
        }

        $base = rtrim((string) config('consultas.providers.infosimples.base_url'), '/');

        // Timeout POR SLUG antes do global: origem reconhecidamente lenta (ex.: `ibama/autuacoes`,
        // média de 212,9s medida no painel em 2026-07-29) estourava o default de 120s e voltava
        // `605` — timeout que parece falha de integração, mas é só o órgão demorando.
        // O teto da InfoSimples é 600s e o worker roda com `--timeout=600`; o clamp evita que uma
        // entrada de config mal calibrada faça o job morrer antes da resposta chegar.
        $timeout = (int) config(
            'consultas.providers.infosimples.timeout_por_slug.'.$slug,
            (int) config('consultas.providers.infosimples.timeout', 120),
        );
        $timeout = max(15, min($timeout, 580));
        $token = (string) config('consultas.providers.infosimples.token');

        $resp = Http::timeout($timeout + 10)->asForm()->post("{$base}/{$slug}", array_merge($params, [
            'token' => $token,
            'timeout' => $timeout,
        ]));

        $body = $resp->json() ?? [];

        // InfoSimples sempre retorna HTTP 200; o resultado real vem no campo `code` do corpo.
        //
        // 🔴 `classificarResposta` (com o CORPO), não `classificar` (só o código): o `612` significa
        // "nada consta" na maior parte das fontes e "a máquina da origem falhou" em algumas
        // respostas, e só o `errors[]` separa as duas. Ver pendência #22 e o docblock do
        // `ClassificadorCodigo`.
        $code = (int) ($body['code'] ?? 0);
        $status = $this->classificador->classificarResposta($code, is_array($body) ? $body : []);

        // Log de gasto: billable/price por chamada (acompanhar consumo real do saldo).
        $cpf = preg_replace('/[^0-9]/', '', (string) ($params['cpf'] ?? ''));
        Log::info('InfoSimples consulta', [
            'slug' => $slug,
            'cnpj' => preg_replace('/[^0-9]/', '', (string) ($params['cnpj'] ?? '')),
            // CPF é dado pessoal: o log operacional guarda só o final, suficiente para correlação.
            'cpf_final' => $cpf !== '' ? substr($cpf, -4) : null,
            'code' => $code,
            'status' => $status,
            'billable' => $body['header']['billable'] ?? null,
            'price' => $body['header']['price'] ?? null,
            // Em falha, errors[] nomeia a causa exata (ex.: qual parâmetro falta no 606) —
            // sem isso o diagnóstico de fonte nova exige re-consulta paga só pra ler o erro.
            'errors' => $code !== 200 ? ($body['errors'] ?? null) : null,
            'code_message' => $code !== 200 ? ($body['code_message'] ?? null) : null,
            // Corpo sem `code` = quem respondeu não foi a API (balanceador, gateway). Sem o status
            // HTTP e o começo do corpo, o `code 0` do lote #773 não tinha como ser diagnosticado.
            'http_status' => $code === 0 ? $resp->status() : null,
            'corpo_inicio' => $code === 0 ? mb_substr($resp->body(), 0, 200) : null,
        ]);

        $mensagem = $body['code_message'] ?? null;
        if (! empty($body['errors']) && is_array($body['errors'])) {
            $mensagem = trim(($mensagem ? $mensagem.' ' : '').implode('; ', $body['errors']));
        }

        return new RespostaProvider(
            $status,
            $code,
            is_array($body) ? $body : [],
            $mensagem ?: null,
            $this->billableDe($body),
            isset($body['header']['price']) ? (float) $body['header']['price'] : null,
        );
    }

    /**
     * `header.billable` como bool estrito. A InfoSimples manda bool nativo, mas resposta
     * malformada/vazia (timeout de transporte, corpo não-JSON) não tem header nenhum — nesse caso
     * devolve `null`, que a camada de saúde lê como NÃO faturado. Ver `RespostaProvider::$billable`.
     */
    private function billableDe(array $body): ?bool
    {
        $billable = $body['header']['billable'] ?? null;

        return $billable === null ? null : filter_var($billable, FILTER_VALIDATE_BOOL);
    }

    /** Allowlists de teste: vazias liberam o respectivo tipo de documento. */
    private function documentoPermitido(array $params): bool
    {
        if (array_key_exists('cpf', $params)) {
            $allowlistCpf = (array) config('consultas.infosimples_teste_cpfs', []);
            if ($allowlistCpf === []) {
                return true;
            }

            $cpf = preg_replace('/[^0-9]/', '', (string) $params['cpf']);

            return in_array($cpf, $allowlistCpf, true);
        }

        if (! array_key_exists('cnpj', $params)) {
            return true;
        }

        $allowlist = (array) config('consultas.infosimples_teste_cnpjs', []);
        if ($allowlist === []) {
            return true;
        }

        $cnpj = preg_replace('/[^0-9]/', '', (string) ($params['cnpj'] ?? ''));

        return in_array($cnpj, $allowlist, true);
    }
}
