<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Support\TelefoneBr;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Código de 6 dígitos no WhatsApp para confirmar o celular do usuário.
 *
 * Vive só no cache (hash + telefone + tentativas). O hash é amarrado ao telefone do momento do
 * envio: trocar o número invalida o código pendente. Envio que falha na Evolution não grava código
 * nem conta no teto — a pessoa não deve pagar com espera por uma falha nossa.
 * Spec: docs/plataforma/verificacao-celular.md.
 */
class CodigoCelularService
{
    public const VALIDADE_SEGUNDOS = 600;

    public const TENTATIVAS = 5;

    public const INTERVALO_REENVIO = 60;

    public const ENVIOS_POR_HORA = 5;

    public function __construct(private EvolutionWhatsappService $evolution) {}

    public function enviar(User $user): void
    {
        $telefone = TelefoneBr::canonico($user->telefone);

        if (! TelefoneBr::ehCelular($telefone)) {
            throw new VerificacaoCelularException('O número cadastrado não é um celular. Troque o número para receber o código.');
        }

        if (($espera = $this->segundosParaReenvio($user)) > 0) {
            throw new VerificacaoCelularException("Aguarde {$espera} segundos para pedir outro código.");
        }

        $porUsuario = $this->enviosRecentes("celular_envios:user:{$user->id}");
        $porTelefone = $this->enviosRecentes("celular_envios:tel:{$telefone}");

        if (count($porUsuario) >= self::ENVIOS_POR_HORA || count($porTelefone) >= self::ENVIOS_POR_HORA) {
            throw new VerificacaoCelularException('Limite de códigos por hora atingido. Tente de novo mais tarde ou fale com o suporte.');
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            $this->evolution->enviarTexto(
                $telefone,
                "Código OficialData: {$codigo} (vale 10 min)"
            );
        } catch (EnvioWhatsappException|ConnectionException $e) {
            Log::warning('verificacao_celular.envio_falhou', ['user_id' => $user->id, 'erro' => $e->getMessage()]);

            throw new VerificacaoCelularException('Não conseguimos enviar o código pelo WhatsApp agora. Tente em alguns minutos ou fale com o suporte.');
        }

        $agora = now()->getTimestamp();

        Cache::put($this->chave($user), [
            'hash' => Hash::make($codigo),
            'telefone' => $telefone,
            'tentativas' => 0,
            'enviado_em' => $agora,
        ], self::VALIDADE_SEGUNDOS);

        Cache::put("celular_envios:user:{$user->id}", [...$porUsuario, $agora], 3600);
        Cache::put("celular_envios:tel:{$telefone}", [...$porTelefone, $agora], 3600);
    }

    public function conferir(User $user, string $codigo): bool
    {
        $pendente = Cache::get($this->chave($user));

        if (! is_array($pendente) || $pendente['telefone'] !== TelefoneBr::canonico($user->telefone)) {
            return false;
        }

        if (! Hash::check(trim($codigo), $pendente['hash'])) {
            $pendente['tentativas']++;
            $pendente['tentativas'] >= self::TENTATIVAS
                ? Cache::forget($this->chave($user))
                : Cache::put($this->chave($user), $pendente, max(1, $pendente['enviado_em'] + self::VALIDADE_SEGUNDOS - now()->getTimestamp()));

            return false;
        }

        Cache::forget($this->chave($user));
        $user->forceFill(['telefone_verificado_em' => now()])->save();

        return true;
    }

    public function segundosParaReenvio(User $user): int
    {
        $pendente = Cache::get($this->chave($user));

        if (! is_array($pendente)) {
            return 0;
        }

        return max(0, $pendente['enviado_em'] + self::INTERVALO_REENVIO - now()->getTimestamp());
    }

    public function temCodigoPendente(User $user): bool
    {
        return is_array(Cache::get($this->chave($user)));
    }

    public function descartar(User $user): void
    {
        Cache::forget($this->chave($user));
    }

    private function chave(User $user): string
    {
        return "celular_codigo:{$user->id}";
    }

    /** @return list<int> */
    private function enviosRecentes(string $chave): array
    {
        $limite = now()->getTimestamp() - 3600;

        return array_values(array_filter((array) Cache::get($chave, []), fn ($t) => $t > $limite));
    }
}
