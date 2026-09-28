<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Stj\CertidaoStjDocumento;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Caminho DIRETO da certidão do STJ: o formulário público do tribunal em vez da revenda. O cliente
 * compra `certidao_stj` e não sabe por onde saiu — quem troca a instância é o
 * {@see \App\Services\Consultas\CaminhoDiretoResolver}, e só com `pronta()`.
 *
 * Medido em 2026-09-28 (`StjCertidoesProvider`): HTTP puro, sem captcha, ~0,4 s, R$ 0. PJ e PF
 * provadas, negativa e positiva — o texto é o mesmo PDF que a revenda entregava.
 *
 * Diferenças de propósito em relação à {@see CertidaoStjFonte}:
 *  - **Validade de 90 dias** a partir da geração. O documento a declara ("Certidão gerada via
 *    internet com validade de noventa dias corridos"); a revenda gravava nula e o alerta de
 *    vencimento ficava cego.
 *  - **Certidão em nome de OUTRO documento é INDETERMINADO**, como no TJDFT: o STJ resolve o nome
 *    na Receita, e o que vale é o que ele certificou, conferido contra o que foi consultado.
 */
class CertidaoStjDiretaFonte implements Fonte, FonteDocumentoVigente
{
    /** O documento declara esta validade, em dias corridos a partir da geração. */
    private const VALIDADE_DIAS = 90;

    public function chave(): string
    {
        return 'certidao_stj_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'stj_certidoes';
    }

    public function slug(): string
    {
        return 'stj-certidoes/emitir';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. Zero aqui daria a certidão de
     * graça a todo plano no dia em que o caminho ligasse; gratuidade é decisão comercial e mora em
     * `fontes_inclusas` (mesma regra da `cnd_federal_direta` e das `certidao_trf*_direta`).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_stj', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas`. Fora dela a troca não acontece e a revenda
     * segue rodando — é também a saída de emergência sem deploy se o STJ mudar o formulário.
     */
    public function pronta(): bool
    {
        return (string) config('consultas.providers.stj_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do STJ exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->documento($alvo)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao STJ.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O STJ não emitiu a certidão. Isso não diz nada sobre existirem processos. Nada foi cobrado.',
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $veredito = $dados['veredito'] ?? null;
        $naCertidao = (string) ($dados['documento_certidao'] ?? '');
        $consultado = (string) ($dados['documento_consultado'] ?? '');

        if ($veredito === null || ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado)) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $veredito === null
                    ? 'O STJ entregou um documento cujo veredito não pôde ser lido. Leia o documento anexo.'
                    : 'O STJ devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
                'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            ]);
        }

        $quantos = $dados['quantidade_processos'] ?? null;
        $segredo = ($dados['segredo_justica'] ?? false) === true;

        return $this->bloco([
            'status' => $veredito === CertidaoStjDocumento::NEGATIVA ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'codigo_seguranca' => $dados['codigo_seguranca'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => $this->validade($dados['emissao_data'] ?? null),
            'quantidade_processos' => $quantos,
            // Um texto por processo (classe, número, registro, autuação), lido do PDF — é o que o
            // card lista, no mesmo padrão da CEAT positiva.
            'processos' => array_values((array) ($dados['processos'] ?? [])),
            'segredo_justica' => $segredo,
            'comprovante' => null,
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            'mensagem' => $veredito === CertidaoStjDocumento::NEGATIVA
                ? 'O Superior Tribunal de Justiça certificou que NÃO CONSTAM processos em trâmite em nome da parte.'
                : 'O Superior Tribunal de Justiça certificou que CONSTAM'
                    .(is_int($quantos) && $quantos > 0 ? " {$quantos} processo".($quantos > 1 ? 's' : '') : ' processos')
                    .' em trâmite em nome da parte, listados abaixo com classe, número, registro e data de autuação.'
                    .($segredo ? ' A certidão declara também processo(s) em segredo de justiça, que o STJ não identifica.' : ''),
        ]);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    private function validade(?string $emissao): ?string
    {
        return DataBr::parse((string) $emissao)?->addDays(self::VALIDADE_DIAS)->format('d/m/Y');
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '';
    }

    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
