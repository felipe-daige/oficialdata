<?php

namespace App\Services\Lgpd;

use App\Models\ConsentLog;
use App\Models\User;
use App\Support\DocumentoLegal;

/**
 * Ponto único de gravação do aceite de um documento legal.
 *
 * Três telas registram aceite (signup, interstitial de re-aceite e o leitor em modal
 * do centro de privacidade). Antes cada uma escrevia as colunas na mão, e bastava
 * uma esquecer de carimbar a versão para o gate de re-aceite entrar em laço. Aqui
 * a operação é uma só: carimba a versão vigente na coluna do documento, atualiza o
 * `terms_accepted_at` (marca do último aceite legal, qualquer que seja o documento)
 * e grava a prova na trilha append-only `consent_logs`.
 */
class AceiteDocumentoService
{
    public function __construct(private ConsentLogService $trilha = new ConsentLogService) {}

    public function aceitar(User $user, string $slug, ?string $ip = null, ?string $userAgent = null): ConsentLog
    {
        $versao = DocumentoLegal::versao($slug);

        $user->forceFill([
            DocumentoLegal::colunaVersao($slug) => $versao,
            'terms_accepted_at' => now(),
        ])->save();

        return $this->trilha->registrar(
            $user->id,
            DocumentoLegal::tipoConsent($slug),
            ConsentLog::ACAO_ACEITE,
            valor: true,
            versao: $versao,
            ip: $ip,
            userAgent: $userAgent,
        );
    }

    /**
     * @param  array<int, string>  $slugs
     * @return array<int, ConsentLog>
     */
    public function aceitarVarios(User $user, array $slugs, ?string $ip = null, ?string $userAgent = null): array
    {
        return array_map(fn (string $slug) => $this->aceitar($user, $slug, $ip, $userAgent), $slugs);
    }
}
