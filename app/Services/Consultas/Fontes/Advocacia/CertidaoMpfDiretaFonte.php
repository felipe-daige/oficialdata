<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Mpf\CertidaoMpfDocumento;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Caminho DIRETO da certidão do MPF: o portal da Sala de Atendimento ao Cidadão pelo robô próprio,
 * em vez da revenda. O cliente compra `certidao_mpf` e não sabe por onde saiu — quem troca a
 * instância é o {@see \App\Services\Consultas\CaminhoDiretoResolver}, e só com `pronta()`.
 *
 * Medido em 2026-09-28 (`RpaMpfProvider`, doc `docs/provedores/mpf/mpf-certidao.md`): Chrome
 * honesto ganha o token do Turnstile, ~8,5 s, R$ 0. PF e PJ, negativa e positiva — o PDF é o mesmo
 * que a revenda entregava.
 *
 * Diferenças de propósito em relação à {@see CertidaoMpfFonte}:
 *  - **Validade lida do documento** ("Válida por 30 dias") a partir da emissão. A revenda gravava
 *    nula e o alerta de vencimento ficava cego.
 *  - **Positiva lista os procedimentos** (etiqueta · ofício/membro), como a do STJ.
 *  - **Certidão em nome de OUTRO documento é INDETERMINADO**: o MPF resolve o nome na Receita, e o
 *    que vale é o que ele certificou, conferido contra o que foi consultado.
 */
class CertidaoMpfDiretaFonte implements Fonte, FonteDocumentoVigente
{
    public function chave(): string
    {
        return 'certidao_mpf_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rpa_mpf';
    }

    public function slug(): string
    {
        return 'mpf/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. Zero aqui daria a certidão de
     * graça a todo plano no dia em que o caminho ligasse; gratuidade é decisão comercial e mora em
     * `fontes_inclusas` (mesma regra da `certidao_stj_direta`).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_mpf', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas` + nó de RPA configurado. Fora dela a troca
     * não acontece e a revenda segue rodando — é também a saída de emergência sem deploy se o MPF
     * mudar a tela ou o captcha.
     */
    public function pronta(): bool
    {
        return (string) config('rpa.mpf.base_url', '') !== ''
            && app(\App\Services\Rpa\RpaClient::class)->configurado()
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do MPF exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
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
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao MPF.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O MPF não emitiu a certidão. Isso não diz nada sobre existirem procedimentos. Nada foi cobrado.',
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $veredito = $dados['veredito'] ?? null;
        $naCertidao = (string) ($dados['documento_certidao'] ?? '');
        $consultado = (string) ($dados['documento_consultado'] ?? '');
        $arquivo = filled($dados['arquivo_rpa'] ?? null) ? ['arquivo_rpa' => trim((string) $dados['arquivo_rpa'])] : [];

        if ($veredito === null || ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado)) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $veredito === null
                    ? 'O MPF entregou um documento cujo veredito não pôde ser lido. Leia o documento anexo.'
                    : 'O MPF devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
            ] + $arquivo);
        }

        $procedimentos = array_values((array) ($dados['procedimentos'] ?? []));
        $quantos = count($procedimentos);

        return $this->bloco([
            'status' => $veredito === CertidaoMpfDocumento::NEGATIVA ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['selo'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => $this->validade($dados['emissao_data'] ?? null, $dados['validade_dias'] ?? null),
            'procedimentos' => $procedimentos,
            'comprovante' => null,
            'mensagem' => $veredito === CertidaoMpfDocumento::NEGATIVA
                ? 'O Ministério Público Federal certificou que NADA CONSTA contra a parte em procedimentos extrajudiciais em tramitação.'
                : 'O Ministério Público Federal certificou que '
                    .($quantos === 1 ? 'CONSTA 1 procedimento extrajudicial' : 'CONSTAM'.($quantos > 1 ? " {$quantos}" : '').' procedimentos extrajudiciais')
                    .' em tramitação contra a parte'
                    .($quantos > 0 ? ', listados abaixo com a etiqueta e o ofício responsável.' : '. Leia o documento anexo.'),
        ] + $arquivo);
    }

    /**
     * Onde o nó de RPA deixou o PDF, relativo a `storage/app` (começa em `rpa/`). O job adota o
     * arquivo e escreve o `arquivo_path` de verdade.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    /** No vocabulário do `CertidaoRegistro`: o PDF adotado do volume é o comprovante. */
    public function blocoCertidao(array $bloco): array
    {
        if (! empty($bloco['arquivo_path'])) {
            return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
        }

        return $bloco;
    }

    private function validade(?string $emissao, mixed $dias): ?string
    {
        if (! is_int($dias) || $dias <= 0) {
            return null;
        }

        return DataBr::parse((string) $emissao)?->addDays($dias)->format('d/m/Y');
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
