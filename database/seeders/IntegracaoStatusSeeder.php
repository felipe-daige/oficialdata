<?php

namespace Database\Seeders;

use App\Models\IntegracaoStatus;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Database\Seeder;

/**
 * Semeia o catálogo de integrações exibido em /app/status e gerido em /app/admin/integracoes.
 *
 * As linhas de CONSULTA são derivadas do catálogo (`advocacia.grupos`), não de uma lista à mão:
 * fonte sem linha aqui é fonte que o breaker automático IGNORA em silêncio (ver
 * `FonteSaudeService::publicar`). A lista fixa anterior cobria 7 fontes enquanto o registry tinha
 * 87 — 80 origens podiam cair sem que nada fosse detectado nem exibido.
 *
 * Roda sozinho a cada 5 min pelo `integracoes:sincronizar` — fonte nova ganha linha sem ninguém
 * lembrar de semear. Idempotente e não-destrutivo: `firstOrCreate` só cria o que falta e nunca sobrescreve o
 * status/mensagem que o admin ajustou. Nome, família e ordem são reconciliados (o catálogo é a
 * fonte da verdade desses três), o que também conserta linhas antigas sem família.
 */
class IntegracaoStatusSeeder extends Seeder
{
    public function run(): void
    {
        $cobertas = $this->semearConsultas();
        $this->semearOrfas($cobertas);
        $this->semearPlataforma();
        $this->semearTecnicas();
    }

    /** Integrações espaciais observadas sem criar fonte comercial PF/PJ. */
    public function semearTecnicas(): void
    {
        foreach ((array) config('onr_mapa.observacoes.onr_mapa', []) as $slug => $item) {
            $ativa = (bool) config('onr_mapa.ativo', false) && $item['habilitada'];
            $linha = IntegracaoStatus::firstOrCreate(['chave' => $item['chave']], [
                'nome' => $item['nome'], 'grupo' => IntegracaoStatus::GRUPO_PLATAFORMA,
                'familia' => 'plataforma', 'ordem' => 950,
                'status' => $ativa ? IntegracaoStatus::STATUS_OPERACIONAL : IntegracaoStatus::STATUS_MANUTENCAO,
                'origem' => $ativa ? IntegracaoStatus::ORIGEM_AUTO : IntegracaoStatus::ORIGEM_ENV,
                'mensagem' => $ativa ? null : 'Mapa por localização ainda não liberado para consulta.',
            ]);
            if ($linha->origem === IntegracaoStatus::ORIGEM_ENV && $ativa) {
                $linha->forceFill(['status' => IntegracaoStatus::STATUS_OPERACIONAL,
                    'origem' => IntegracaoStatus::ORIGEM_AUTO, 'mensagem' => null]);
                $this->salvarSeMudou($linha);
            }
        }
    }

    /** @return list<string> chaves cobertas por alguma família do catálogo */
    private function semearConsultas(): array
    {
        $registry = app(FonteRegistry::class);
        $ordem = 0;
        $cobertas = [];

        foreach ((array) config('advocacia.grupos', []) as $chaveFamilia => $familia) {
            foreach ((array) ($familia['fontes'] ?? []) as $chave) {
                // Só fonte com classe registrada: chave que existe apenas no catálogo comercial
                // (integração ainda não escrita) não tem origem para monitorar.
                if ($registry->get($chave) === null) {
                    continue;
                }

                $ordem++;
                $linha = IntegracaoStatus::firstOrCreate(
                    ['chave' => $chave],
                    [
                        'nome' => $this->nomeDe($chave),
                        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
                        'familia' => $chaveFamilia,
                        'ordem' => $ordem,
                        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
                        'origem' => IntegracaoStatus::ORIGEM_AUTO,
                    ],
                );

                // Reconcilia só metadado de catálogo — NUNCA status/origem/mensagem do operador.
                $this->salvarSeMudou($linha->forceFill([
                    'nome' => $this->nomeDe($chave),
                    'familia' => $chaveFamilia,
                    'ordem' => $ordem,
                ]));

                $cobertas[] = $chave;
            }
        }

        return $cobertas;
    }

    /**
     * Fonte REGISTRADA que nenhuma família do catálogo lista (ex.: `trt_processos`, `certidao_tjsp`
     * ligados pelo monitoramento). Sem linha própria elas seriam invisíveis ao breaker — o mesmo
     * buraco que este seeder existe para fechar. Caem em "Outras" até ganharem família.
     *
     * @param  list<string>  $cobertas
     */
    private function semearOrfas(array $cobertas): void
    {
        $ordem = 900;

        foreach (array_keys(app(FonteRegistry::class)->todas()) as $chave) {
            if (in_array($chave, $cobertas, true)) {
                continue;
            }

            $ordem++;
            $linha = IntegracaoStatus::firstOrCreate(
                ['chave' => $chave],
                [
                    'nome' => $this->nomeDe($chave),
                    'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
                    'familia' => 'outras',
                    'ordem' => $ordem,
                    'status' => IntegracaoStatus::STATUS_OPERACIONAL,
                    'origem' => IntegracaoStatus::ORIGEM_AUTO,
                ],
            );

            $this->salvarSeMudou($linha->forceFill(['nome' => $this->nomeDe($chave), 'ordem' => $ordem]));
        }
    }

    /**
     * Roda a cada 5 min (`integracoes:sincronizar`): `save()` de linha limpa ainda dispara o
     * `saved`, que derruba o cache de saúde — ~280 vezes por passada, à toa.
     */
    private function salvarSeMudou(IntegracaoStatus $linha): void
    {
        if ($linha->isDirty()) {
            $linha->save();
        }
    }

    private function nomeDe(string $chave): string
    {
        return (string) config("consultas.fonte_nome.{$chave}", $chave);
    }

    private function semearPlataforma(): void
    {
        $catalogo = [
            ['chave' => 'pagamento', 'nome' => 'Pagamento (Mercado Pago)', 'ordem' => 1],
            ['chave' => 'whatsapp', 'nome' => 'WhatsApp', 'ordem' => 2],
            ['chave' => 'importacao_efd', 'nome' => 'Importação EFD', 'ordem' => 3],
            ['chave' => 'mensageria_email', 'nome' => 'Mensageria / E-mail', 'ordem' => 4],
        ];

        foreach ($catalogo as $item) {
            $linha = IntegracaoStatus::firstOrCreate(
                ['chave' => $item['chave']],
                [
                    'nome' => $item['nome'],
                    'grupo' => IntegracaoStatus::GRUPO_PLATAFORMA,
                    'familia' => 'plataforma',
                    'ordem' => $item['ordem'],
                    'status' => IntegracaoStatus::STATUS_OPERACIONAL,
                ],
            );

            $this->salvarSeMudou($linha->forceFill(['familia' => 'plataforma']));
        }
    }
}
