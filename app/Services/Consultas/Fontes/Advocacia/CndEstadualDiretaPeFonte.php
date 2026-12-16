<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazPeCertidaoProvider;

final class CndEstadualDiretaPeFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'PE';

    public const GATE = 'cnd_estadual_direta_pe';

    public function provider(): string
    {
        return SefazPeCertidaoProvider::NOME;
    }

    public function slug(): string
    {
        return 'sefaz-pe/certidao-regularidade-fiscal';
    }

    public function liberada(): bool
    {
        return parent::pronta();
    }

    public function pronta(): bool
    {
        return $this->liberada() && trim((string) config('rpa.sefaz_pe.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return (($alvo['_cnd_pe_propria'] ?? false) !== true || $this->pronta())
            && parent::aplicavelPara($alvo)
            && SefazPeCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ! $this->pronta()
            ? 'A emissão própria da Certidão de Regularidade Fiscal da SEFAZ-PE está indisponível.'
            : parent::motivoIndisponivel($alvo);
    }

    public function motivoSemReteste(): string
    {
        return 'A SEFAZ-PE não entregou uma certidão conferível. O pedido não será reenviado automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $blocos = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($blocos[$this->chave()])) {
            $blocos[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $blocos[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            foreach (['escopo', 'protocolo', 'irregularidades', 'validade_calculada', 'valida_licitacao', 'invalida_licitacao', 'ressalva_licitacao'] as $campo) {
                $blocos[$this->chave()][$campo] = $raw[$campo] ?? null;
            }
        }

        return $blocos;
    }

    protected function documento(array $alvo): string
    {
        return preg_replace('/[.\/-]/', '', trim((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''))) ?? '';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-PE';
    }

    protected function estado(): string
    {
        return 'Pernambuco';
    }

    protected function frase(array $raw): string
    {
        $mensagem = 'Certidão de Regularidade Fiscal da SEFAZ-PE. Situação no PDF: '.$this->veredito($raw).'.';

        if (! empty($raw['ressalva_licitacao'])) {
            return $mensagem.' '.$raw['ressalva_licitacao'];
        }

        return ($raw['valida_licitacao'] ?? null) === true
            ? $mensagem.' O documento declara validade para licitação.'
            : $mensagem;
    }
}
