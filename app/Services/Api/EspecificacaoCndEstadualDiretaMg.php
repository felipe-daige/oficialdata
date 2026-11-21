<?php

namespace App\Services\Api;

/**
 * CDT — Certidão de Débitos Tributários da SEFAZ-MG, num endpoint só desta UF.
 *
 * ✅ **ABERTA ao cliente**: o caminho de MG (`sefaz_mg_cdt`) é um dos dois desta família com gate
 * liberado — o outro é o RS. Smoke pago autorizado no protocolo 1098 (09/11/2026), `200` com
 * certidão NEGATIVA emitida pela SEFAZ-MG, código `2F99F9BECF6359BBFEC0A248D4412060`.
 *
 * 🔴 **Não é RPA.** O portal exige LOGIN, e o login é o certificado digital A1 no handshake TLS
 * (mTLS). Depois de autenticado, o fluxo inteiro fecha em HTTP: a consulta é um `GET` que já
 * devolve o PDF em base64. O RPA chegou a ser montado para este alvo e foi descartado.
 *
 * 🔴 **Os dois caminhos pela InfoSimples estão fechados** (`620` faturado no GOV.BR, `604` na cifra
 * de parâmetros deles). Esta é a única forma de vender a CND estadual de Minas hoje.
 *
 * ⚠️ **A classe conserva o nome `...DiretaMg` de propósito** — renomeá-la não acrescenta nada e o
 * nome é citado em docs e handoffs. O que MUDOU em 10/11/2026 foi a `chaveFonte()`: era
 * `cnd_estadual_direta_mg` (a chave da fonte registrada, usada pela TELA) e agora é `cnd_estadual`
 * com a UF fixada, igual às dezesseis irmãs. É a mesma SEFAZ, o mesmo robô e o mesmo preço; o que
 * se ganha é um contrato só para os dezessete endpoints, e o ramo de API do
 * {@see \App\Services\Consultas\CaminhoDiretoResolver} — que nunca devolve revenda — passando a
 * valer para MG também. A tela segue em `cnd_estadual_direta_mg`, intocada.
 *
 * Desenho, preço e derivação de `integravel()`: {@see EspecificacaoCndEstadualPorUfBase}.
 * Medição fim a fim: `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
 */
class EspecificacaoCndEstadualDiretaMg extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'MG';

    protected const ORGAO = 'SEFAZ-MG';

    protected const ESTADO = 'Minas Gerais';

    /**
     * Sobrescreve o piso derivado da base: MG está VENDIDA, com ato real.
     *
     * 🔴 O `pronta()` desta UF exige `temCertificado()` ({@see CndEstadualDiretaMgFonte}), e o
     * certificado não é critério de catálogo: um A1 expirado é indisponibilidade retentável, não
     * descatalogação. Deixar a derivação decidir aqui tiraria MG da vitrine, do `/openapi.json` e da
     * documentação no dia em que o certificado vencesse — enquanto o desfecho correto, que já
     * acontece, é a consulta morrer em `602` sem cobrar. Ver o docblock da base.
     *
     * Prova: protocolo 1098, 09/11/2026, `200` com certidão NEGATIVA da SEFAZ-MG, código
     * `2F99F9BECF6359BBFEC0A248D4412060`, válida até 07/02/2027.
     */
    public function integravel(): bool
    {
        return true;
    }

    /**
     * As três da família mais a do certificado — que é de MG, não da família: só aqui a porta é
     * mTLS, e a validade do NOSSO certificado é a disponibilidade da fonte.
     */
    public function notas(): array
    {
        return array_merge(parent::notas(), [
            [
                'titulo' => 'O certificado é nosso, não seu',
                'nivel' => 'info',
                'paragrafos' => [
                    'O acesso ao portal é feito com o certificado A1 da OficialData no handshake TLS. Você não '
                        .'envia certificado, não configura mTLS e não precisa ter procuração eletrônica.',
                    'O que isso significa na prática: a disponibilidade desta fonte depende da validade do '
                        .'NOSSO certificado. Ele expirar é indisponibilidade, e é retentável.',
                ],
            ],
        ]);
    }
}
