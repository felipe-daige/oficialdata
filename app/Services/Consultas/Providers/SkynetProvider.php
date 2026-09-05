<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Log;

/**
 * Provedor servido por um BOT de Telegram, através da ponte MTProto.
 *
 * É o provedor mais estranho da casa e vale dizer por quê: não há API, não há envelope e não há
 * contrato. Do outro lado existe um bot de terceiro que responde texto formatado para humano, e a
 * ponte é uma conta de usuário real conversando com ele. Ver `docs/plataforma/telegram.md`.
 *
 * Entra aqui, e não num caminho próprio, pelo mesmo motivo do `cetesb` e do `rfb_dump`: herda job,
 * progresso, throttle, estorno, trilha e detecção de saúde sem escrever nada disso de novo.
 *
 * 🔴 **`billable` registra quem absorve o custo e se a falha pode ser retestada sozinha.** A ponte
 * distingue recusa NO PORTÃO (em pausa, teto batido, congelada) — nada saiu, ninguém cobrou,
 * `false` — de resposta que voltou do bot, que consumiu consulta do nosso plano lá, `true`. Falha
 * técnica sem entrega é estornada ao cliente nos dois casos; se a origem faturou, a OficialData
 * absorve o custo e não autoriza reteste automático.
 */
class SkynetProvider implements ConsultaProvider
{
    public function __construct(private readonly PonteClient $ponte) {}

    public function nome(): string
    {
        return 'skynet';
    }

    /**
     * @param  string  $slug  O comando, com a grafia exata (`/cpf3`, `/nome`).
     * @param  array{argumento?: string, timeout?: int}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $argumento = trim((string) ($params['argumento'] ?? ''));

        if ($argumento === '') {
            return new RespostaProvider('fatal', 0, [], 'Argumento vazio.', billable: false);
        }

        try {
            $r = $this->ponte->perguntar(
                "{$slug} {$argumento}",
                null,
                (int) ($params['timeout'] ?? config('telegram.skynet.timeout', 90)),
            );
        } catch (PonteIndisponivel $e) {
            // Recusa no portão: nada saiu. `billable: false` faz o motor estornar e o breaker
            // contar como indisponibilidade da origem — que é exatamente o que é.
            return new RespostaProvider(
                $e->retentavel() ? 'retry' : 'fatal',
                0,
                ['erro' => $e->codigo],
                $e->getMessage(),
                billable: false,
            );
        }

        if (! ($r['respondeu'] ?? false)) {
            // 🔴 Silêncio é o pior caso: a consulta PODE ter sido consumida do outro lado e a
            // resposta ter se perdido. `billable: null` (não informado) é a leitura honesta — o
            // motor trata como não faturada e devolve o dinheiro do cliente, e quem come o risco
            // somos nós, que é onde ele deve ficar.
            return new RespostaProvider('retry', 0, [], 'O bot não respondeu dentro do prazo.');
        }

        $partes = [];
        foreach ($r['respostas'] ?? [] as $resposta) {
            if (filled($resposta['texto'] ?? null)) {
                $partes[] = trim((string) $resposta['texto']);
            }
            if (filled($resposta['arquivo']['conteudo'] ?? null)) {
                $partes[] = trim((string) $resposta['arquivo']['conteudo']);
            }
        }
        $texto = trim(implode("\n\n", $partes));

        // 🔴 O bot respondeu — mas respondeu O QUÊ? Sem esta pergunta, aviso de limite do plano,
        // sessão recusada e mudança de formato viravam `nao_encontrado`: cobrado, não estornável e
        // gravado no acervo como "nada consta" sobre alguém que a origem nunca consultou.
        // O "não achei" da origem chega SEM par `CHAVE: valor`, então ele tem de ser reconhecido
        // antes do portão de formato — senão vira `retry`: estornado, com a consulta do plano já
        // gasta do outro lado e a tela dizendo que não deu para consultar. É resposta final, e
        // por isso é faturada como qualquer outro nada consta.
        if (RespostaSkynet::naoEncontrado($texto)) {
            return new RespostaProvider(
                'nao_encontrado',
                200,
                ['texto' => $texto, 'estruturado' => []],
                billable: true,
            );
        }

        if (! RespostaSkynet::reconhecida($slug, $texto)) {
            Log::warning('skynet: resposta fora do formato', [
                'comando' => $slug,
                // O texto inteiro é dado pessoal de terceiro; o começo basta para o operador
                // reconhecer um aviso de plano e ir olhar a conta do bot.
                'trecho' => mb_substr($texto, 0, 120),
            ]);

            return new RespostaProvider(
                'retry',
                200,
                ['texto' => $texto],
                'A origem respondeu fora do formato conhecido. A consulta não foi faturada.',
                billable: false,
            );
        }

        $estruturado = $this->estruturar($slug, $texto);

        return new RespostaProvider(
            $this->classificar($slug, $estruturado),
            200,
            ['texto' => $texto, 'estruturado' => $estruturado],
            billable: true,
        );
    }

    /** @return array<string, mixed> */
    private function estruturar(string $slug, string $texto): array
    {
        return match ($slug) {
            '/nome' => RespostaSkynet::nome($texto),
            // Mesma forma do `/nome`, chave do documento diferente (`CPF/CNPJ`). Ver o parser.
            '/email' => RespostaSkynet::email($texto),
            // Registro ÚNICO com endereço — não é lista.
            '/telefone' => RespostaSkynet::telefone($texto),
            '/placa' => RespostaSkynet::placa($texto),
            default => RespostaSkynet::cpf($texto),
        };
    }

    /**
     * Alvo sem ficha não é erro: é resposta. `nao_encontrado` mantém o resultado no acervo dizendo
     * que a busca aconteceu e não achou — apagar isso faria o usuário pagar de novo pela mesma
     * pergunta já respondida.
     *
     * ⚠️ Só chega aqui o texto que {@see RespostaSkynet::reconhecida()} já aceitou como resposta
     * deste comando. É o que separa "não achei" de "não respondi": sem o portão, um aviso de
     * limite de plano gravava nada consta sobre quem nunca foi consultado.
     */
    private function classificar(string $slug, array $estruturado): string
    {
        $achou = match ($slug) {
            '/nome', '/email' => ($estruturado['candidatos'] ?? []) !== [],
            // A âncora é o DOCUMENTO do titular, não o telefone ecoado: a origem repete o número
            // consultado no cabeçalho mesmo quando não tem ninguém para ele. Ancorar no telefone
            // classificaria toda linha desconhecida como `sucesso` — e `sucesso` sem titular
            // gravaria uma ficha vazia por cima de uma busca que não achou.
            '/telefone' => ($estruturado['documento'] ?? null) !== null,
            // A âncora do `/placa` é a PLACA, não o proprietário: veículo existe e ainda assim
            // pode voltar sem o bloco de pessoa (a base do Detran omite em alguns estados). Exigir
            // o proprietário aqui gravaria `nao_encontrado` sobre um registro que a origem achou —
            // e `nao_encontrado` é resposta final, não erro: o cliente não teria como refazer.
            '/placa' => ($estruturado['placa'] ?? null) !== null,
            default => ($estruturado['cpf'] ?? null) !== null,
        };

        return $achou ? 'sucesso' : 'nao_encontrado';
    }
}
