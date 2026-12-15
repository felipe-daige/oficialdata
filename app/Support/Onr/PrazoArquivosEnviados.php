<?php

namespace App\Support\Onr;

use App\Models\CertidaoPedido;
use App\Models\MatriculaLeitura;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Prazo dos arquivos que o cliente envia (15/12/2026, LGPD): são documentos de terceiros, não a nossa trilha fiscal.
 *
 * - O original de `/v1/anexos` e das telas (`anexos-onr/...`, {@see AnexosOnr}) só serve para o pedido: apagado 30 dias
 *   depois do envio, a não ser que um pedido ainda em andamento o cite.
 * - A cópia do "Já tenho a matrícula" (`comprovantes/{dono}/leitura-{sha}.pdf`) e a explicação dela: 6 meses, o mesmo
 *   prazo da Ficha. A linha da leitura fica (é também o registro da compra), sem o resultado, em `apagada`.
 * Matrícula comprada no cartório não entra: é documento nosso, com a leitura dela.
 */
final class PrazoArquivosEnviados
{
    public const DIAS_ANEXO = 30;

    public const MESES_LEITURA = 6;

    /** Estados de pedido do ONR que ainda vão ler o arquivo. Os demais, parados há mais de 30 dias, já não leem. */
    private const ESTADOS_VIVOS = ['%\_cotando', '%\_enviando', 'qualif_aguarda'];

    /** @return array{anexos: int, leituras: int} */
    public function apagarVencidos(): array
    {
        return ['anexos' => $this->anexos(), 'leituras' => $this->leituras()];
    }

    private function anexos(): int
    {
        $disco = Storage::disk('local');
        $limite = CarbonImmutable::now()->subDays(self::DIAS_ANEXO);
        $apagados = 0;
        foreach ($disco->files(AnexosOnr::DIR, true) as $meta) {
            if (! str_ends_with($meta, '.json')) {
                continue;
            }
            $info = json_decode((string) $disco->get($meta), true);
            $enviado = is_array($info) && isset($info['enviado_em'])
                ? CarbonImmutable::parse($info['enviado_em']) : CarbonImmutable::createFromTimestamp($disco->lastModified($meta));
            $token = basename($meta, '.json');
            if ($enviado->greaterThan($limite) || $this->emUso($token)) {
                continue;
            }
            $disco->delete([$meta, substr($meta, 0, -5).'.pdf', substr($meta, 0, -5).'.jpg']);
            $apagados++;
        }

        return $apagados;
    }

    private function emUso(string $token): bool
    {
        $citado = fn ($q) => $q->whereRaw('alvo_contexto::text like ?', ['%'.$token.'%'])->orWhereRaw('correlacao::text like ?', ['%'.$token.'%']);

        return CertidaoPedido::where($citado)->where(function ($q) {
            $q->whereIn('estado', CertidaoPedido::ABERTOS)->orWhere('updated_at', '>', now()->subDays(self::DIAS_ANEXO));
            foreach (self::ESTADOS_VIVOS as $estado) {
                $q->orWhere('estado', 'like', $estado);
            }
        })->exists();
    }

    private function leituras(): int
    {
        $disco = Storage::disk('local');
        $apagadas = 0;
        MatriculaLeitura::where('origem', 'documento')->where('arquivo_path', 'like', 'comprovantes/%/leitura-%')
            ->where('status', '!=', MatriculaLeitura::STATUS_APAGADA)->where('created_at', '<', now()->subMonthsNoOverflow(self::MESES_LEITURA))
            ->whereNotIn('status', MatriculaLeitura::EM_ANDAMENTO)
            ->eachById(function (MatriculaLeitura $l) use ($disco, &$apagadas) {
                $disco->delete($l->arquivo_path);
                $l->update(['status' => MatriculaLeitura::STATUS_APAGADA, 'leitura' => null, 'alertas' => null,
                    'motivo' => 'Apagada '.self::MESES_LEITURA.' meses depois do envio.']);
                $apagadas++;
            });

        return $apagadas;
    }
}
