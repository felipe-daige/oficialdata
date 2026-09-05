<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Fontes\Concerns\CredencialGovBr;

/**
 * Base das fontes InfoSimples que exigem login GOV.BR do SOLICITANTE (SIGEF, situação fiscal PF) E
 * devolvem CERTIDÃO/veredito. O GOV.BR autentica o REQUERENTE (o advogado/sistema), não o alvo — o
 * alvo vem por cpf/cnpj nos params da subclasse. login_cpf+login_senha vão em CADA chamada.
 *
 * A leitura da credencial e a detecção do `620` moram na trait `Concerns\CredencialGovBr`, porque
 * também servem a fonte de DADO com login (ficha da JUCESP), que não tem veredito e portanto não
 * pode herdar desta base.
 *
 * pronta() exige a credencial presente: sem login GOV.BR a fonte não roda (não cobra 608 de login).
 */
abstract class FonteGovBrInfoSimples extends FonteCertidaoInfoSimples implements FonteComDiagnostico
{
    use CredencialGovBr;

    public function pronta(): bool
    {
        return parent::pronta()
            && $this->validadaParaPublico()
            && $this->temCredencialGovBr();
    }

    /**
     * Params base = documento do ALVO (cpf|cnpj por tipo_pessoa) + credencial GOV.BR do
     * solicitante. A subclasse acrescenta os campos próprios (codigo_imovel, pagina...).
     */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + $this->credencialGovBr();
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // 620 de autorização pendente → bloco próprio (status AUTORIZACAO_PENDENTE) com orientação
        // e URL. Persiste (o card mostra "autorize uma vez", não "erro"). Sem flag indeterminado:
        // é estado acionável, não falha definitiva. A cobrança do 620 é da InfoSimples (billable).
        if ($status === 'erro_participante' && $this->ehAutorizacaoPendente($raw)) {
            return $this->bloco([
                'status' => 'AUTORIZACAO_PENDENTE',
                'mensagem' => 'Autorize uma vez o acesso a este serviço no GOV.BR e refaça a consulta.',
                'url_autorizacao' => $this->urlAutorizacao($raw),
                'detalhe_origem' => $this->mensagem($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }
}
