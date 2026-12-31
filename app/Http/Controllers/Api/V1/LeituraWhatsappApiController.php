<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\WhatsappController;
use App\Models\Account;
use App\Models\WhatsappMensagem;
use App\Services\Api\DocumentosApi;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Services\Whatsapp\RepasseLeituraFicha;
use App\Support\Api\RespostaApi;
use App\Support\Whatsapp\ExtratorMensagem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A volta da leitura pelo WhatsApp: a Ficha baixa a foto ou o PDF e responde. Só a conta da Ficha, e só sobre mensagem
 * que {@see RepasseLeituraFicha} entregou a ela nas últimas 48 horas: não dá para escrever a um número qualquer.
 */
class LeituraWhatsappApiController extends Controller
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private RepasseLeituraFicha $repasse, private EvolutionWhatsappService $evolution) {}

    public function midia(Request $request, string $mensagem): Response
    {
        $linha = $this->mensagem((int) $mensagem);
        $midia = $linha ? ExtratorMensagem::midia((array) data_get($linha->payload, 'message', [])) : null;
        if ($midia === null) {
            return $this->naoEncontrada($request);
        }
        // O tamanho declarado evita baixar o que não serve; os bytes são conferidos de novo depois.
        $baixada = ($midia['tamanho'] ?? 0) > self::MAX_BYTES ? false : $this->evolution->baixarMidia($linha->remote_message_id);
        if ($baixada === null) {
            return RespostaApi::erroTransporte(503, 'Arquivo indisponível.', ['Não conseguimos baixar o arquivo do WhatsApp agora.'], $request);
        }
        if ($baixada === false || strlen($baixada['bytes']) > self::MAX_BYTES) {
            return RespostaApi::erroTransporte(413, 'Arquivo grande demais.', ['O arquivo pode ter até 15 MB.'], $request);
        }

        return response($baixada['bytes'], 200, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store']);
    }

    public function responder(Request $request, string $mensagem): JsonResponse
    {
        $linha = $this->mensagem((int) $mensagem);
        if ($linha === null) {
            return $this->naoEncontrada($request);
        }
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000'], 'chave' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'encerrar' => ['sometimes', 'boolean']]);
        $conversa = $linha->conversa;
        $trava = 'ficha-leitura-whatsapp:resposta:'.$dados['chave'];
        if (Cache::add($trava, true, now()->addDays(7))) {
            try {
                $enviada = $this->evolution->enviarTexto($conversa->remote_jid, $dados['texto']);
            } catch (\Throwable $e) {
                // Só a recusa garante que nada saiu. No tempo esgotado a mensagem pode ter saído: não manda de novo.
                if ($e instanceof EnvioWhatsappException && $e->recusada) {
                    Cache::forget($trava);
                }
                report($e);

                return RespostaApi::erroTransporte(503, 'Resposta não enviada.', ['O WhatsApp não confirmou o envio.'], $request);
            }
            rescue(function () use ($conversa, $enviada, $dados) {
                WhatsappMensagem::updateOrCreate(['whatsapp_conversa_id' => $conversa->id, 'remote_message_id' => $enviada['key']['id']],
                    ['direcao' => 'enviada', 'from_me' => true, 'tipo' => 'text', 'corpo' => $dados['texto'], 'status_entrega' => 'enviada']);
                $conversa->update(['ultima_mensagem_preview' => Str::limit($dados['texto'], 120), 'ultima_mensagem_em' => now()]);
                WhatsappController::bumpVersao($conversa->id);
            });
        }
        if ($dados['encerrar'] ?? false) {
            $this->repasse->encerrar($conversa->id);
        }

        return RespostaApi::sucessoSemCobranca([['enviada' => true]], $request);
    }

    private function mensagem(int $id): ?WhatsappMensagem
    {
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        $liberada = RepasseLeituraFicha::ligado() && app(DocumentosApi::class)->podeUsar($conta)
            && in_array((int) $conta->id, (array) config('api.relatorios.marca_ficha', []), true);

        return $liberada ? $this->repasse->repassada($id) : null;
    }

    private function naoEncontrada(Request $request): JsonResponse
    {
        return RespostaApi::erroTransporte(404, 'Mensagem não encontrada.', ['Esta mensagem não está aberta para a leitura.'], $request);
    }
}
