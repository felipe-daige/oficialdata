<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Situação cadastral de CPF direto no portal da Receita, por robô próprio — R$ 0 de provedor, no
 * lugar da InfoSimples `receita-federal/cpf`. Molde do `RpaCrfFgtsProvider`: devolve o envelope no
 * FORMATO DA INFOSIMPLES (`data[0]` com o vocabulário que `CadastroPfFonte::normalizar()` lê), então
 * a fonte (mesma chave `cadastro_pf`) não ganha ramo novo.
 *
 * 🔴 **Sem fallback pago.** Robô não passou = INDETERMINADO/retry sem cobrar. A InfoSimples só volta
 * desligando `consultas.cadastro_pf_provider`. `billable` é sempre `false` (robô nosso não é faturado
 * por ninguém). `origemRespondeu` só é `true` quando a Receita respondeu SOBRE o alvo (sucesso ou
 * não-encontrado) — senão falha de captcha/navegador votaria no breaker como queda de origem (lição
 * da CNDT, memory `feedback_breaker_billable_nao_cobre_robo_proprio`).
 *
 * Contrato e medições: docs/provedores/receita-federal/cadastro-pf.md
 */
class RpaCadastroPfProvider implements ConsultaProvider
{
    /** Falhas em que repetir não adianta: exigem gente (config do nó) ou a entrada está errada. */
    private const FATAIS = ['RPA_NAO_CONFIGURADO', 'ENTRADA_INVALIDA'];

    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_cadastro_pf';
    }

    /**
     * @param  array{cpf?:string, documento?:string, birthdate?:string}  $params  os MESMOS params da InfoSimples
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf'] ?? $params['documento'] ?? '')) ?? '';
        $nascimento = str_replace('-', '', (string) ($params['birthdate'] ?? ''));

        if (strlen($cpf) !== 11) {
            return $this->falha('ENTRADA_INVALIDA', 'A situação cadastral precisa do CPF do titular.');
        }

        $r = $this->rpa()->cadastroPfConsultar($cpf, $nascimento);

        return match ((string) ($r['estado'] ?? '')) {
            'SUCESSO' => $this->sucesso($r),
            'NAO_ENCONTRADO' => new RespostaProvider(
                'nao_encontrado',
                404,
                ['code' => 404, 'errors' => [(string) ($r['mensagem'] ?? 'CPF não encontrado na Receita.')]],
                (string) ($r['mensagem'] ?? null),
                billable: false,
                price: 0.0,
                origemRespondeu: true,
            ),
            default => $this->falha((string) ($r['codigo'] ?? 'DESCONHECIDO'), (string) ($r['mensagem'] ?? 'O robô da situação cadastral não concluiu.')),
        };
    }

    private function sucesso(array $r): RespostaProvider
    {
        $nome = trim((string) ($r['nome'] ?? ''));
        $situacao = trim((string) ($r['situacao'] ?? ''));

        // "Sem os campos essenciais não há veredito": REGULAR sem nome é defeito de navegação, não
        // sucesso — mesma regra de CndFederal::analisar e do RpaCrfFgtsProvider. Retry, sem cobrar.
        if ($nome === '' || $situacao === '') {
            return $this->falha('FORMA_INESPERADA', 'A Receita respondeu, mas os campos não foram lidos. Nada foi cobrado.');
        }

        return new RespostaProvider('sucesso', 200, ['data' => [array_filter([
            // Vocabulário da InfoSimples, para `CadastroPfFonte::normalizar()` ler sem ramo novo.
            'situacao_cadastral' => $situacao,
            'nome' => $nome,
            'cpf' => $r['cpf'] ?? null,
            'data_nascimento' => $r['data_nascimento'] ?? null,
            'data_inscricao' => $r['data_inscricao'] ?? null,
            // `ano_obito` NÃO passa pelo array_filter (0 é válido = vivo); vai fora dele.
            'consulta_comprovante' => $r['codigo_controle'] ?? null,
            // Caminho do comprovante arquivado pelo nó (relativo a storage/app), adotado pelo job.
            'arquivo_rpa' => $r['arquivo'] ?? null,
        ], fn ($v) => $v !== null && $v !== '') + ['ano_obito' => (int) ($r['ano_obito'] ?? 0)]]],
            null, billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $codigo, string $mensagem): RespostaProvider
    {
        Log::warning('cadastro-pf: robô não entregou', ['codigo' => $codigo, 'mensagem' => $mensagem]);

        return new RespostaProvider(
            in_array($codigo, self::FATAIS, true) ? 'fatal' : 'retry',
            0,
            ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            // Falha do robô nunca prova que a Receita caiu: fora do breaker.
            origemRespondeu: false,
        );
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
