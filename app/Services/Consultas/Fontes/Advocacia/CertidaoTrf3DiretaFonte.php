<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Trf3\CertidaoTrf3Documento;
use App\Support\Documento;

/**
 * Caminho DIRETO da certidão do TRF3 (Justiça Federal de SP e MS): o formulário público do tribunal
 * pelo robô próprio. O cliente compra `certidao_trf3` e não sabe por onde saiu — quem troca a
 * instância é o {@see \App\Services\Consultas\CaminhoDiretoResolver}, e só com `pronta()`.
 *
 * Medido em 2026-09-28 (`RpaTrf3Provider`, doc `docs/plataforma/rpa/trf3-trf6-certidao.md`): 13–18 s,
 * R$ 0, PF e PJ, negativa e positiva.
 *
 * Diferenças de propósito em relação à {@see CertidaoTrf3Fonte} (revenda):
 *  - **Pede pelo DOCUMENTO**, não pelo nome. A revenda era nome-first porque o endpoint dela recusava
 *    documento e nome juntos; o tribunal aceita o documento sozinho e resolve o nome na Receita.
 *  - **Positiva lista os processos** (número · classe · situação · juízo · parte), como a do STJ.
 *  - **Certidão em nome de OUTRO documento é INDETERMINADO**, conferida contra o que foi consultado.
 *  - **Sem validade.** Os 90 dias do texto são do código de autenticidade, não da certidão — a mesma
 *    leitura da `CertidaoTrfDiretaFonteBase`.
 */
class CertidaoTrf3DiretaFonte implements Fonte, FonteDocumentoVigente
{
    /** O tipo na grafia do formulário do TRF3 (`CIVEL` | `CRIMINAL`). Abrangência sempre regional. */
    protected function tipo(): string
    {
        return 'CIVEL';
    }

    /** A chave VENDIDA — o preço mora nela. A criminal é vendida por si (sem gêmea paga). */
    protected function chaveVendida(): string
    {
        return 'certidao_trf3';
    }

    /** Como a certidão descreve os processos: "cíveis", "criminais" ou "com potencial de gerar inelegibilidade". */
    private function classes(): string
    {
        return match ($this->tipo()) {
            'CRIMINAL' => 'criminais',
            'ELEITORAL' => 'com potencial de gerar inelegibilidade',
            default => 'cíveis',
        };
    }

    public function chave(): string
    {
        return 'certidao_trf3_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rpa_trf3';
    }

    public function slug(): string
    {
        return 'trf3/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. Zero aqui daria a certidão de
     * graça a todo plano no dia em que o caminho ligasse; gratuidade mora em `fontes_inclusas`.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chaveVendida(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas` + nó de RPA configurado. Tirar da lista é a
     * saída de emergência sem deploy se o TRF3 mudar a tela ou o captcha.
     */
    public function pronta(): bool
    {
        return (string) config('rpa.trf3.base_url', '') !== ''
            && app(\App\Services\Rpa\RpaClient::class)->configurado()
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do TRF3 exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->documento($alvo), 'tipo' => $this->tipo()];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TRF3.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O TRF3 não emitiu a certidão. Isso não diz nada sobre existirem processos. Nada foi cobrado.',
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
                    ? 'O TRF3 entregou uma certidão cujo resultado não pôde ser lido. Leia o documento anexo.'
                    : 'O TRF3 devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
            ] + $arquivo);
        }

        $processos = array_values((array) ($dados['processos'] ?? []));
        $quantos = count($processos);
        $abrangencia = trim((string) ($dados['abrangencia'] ?? ''));

        return $this->bloco([
            'status' => $veredito === CertidaoTrf3Documento::NEGATIVA ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'codigo_verificacao' => $dados['codigo_seguranca'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => null,
            'abrangencia' => $abrangencia !== '' ? $abrangencia : null,
            'quantidade_processos' => $veredito === CertidaoTrf3Documento::POSITIVA ? $quantos : 0,
            'processos' => $processos,
            'comprovante' => null,
            'mensagem' => $veredito === CertidaoTrf3Documento::NEGATIVA
                ? 'A Justiça Federal da 3ª Região (SP e MS) certificou que NÃO CONSTAM processos '.$this->classes().' em tramitação contra a parte.'
                : 'A Justiça Federal da 3ª Região (SP e MS) certificou que CONSTAM'
                    .($quantos > 0 ? " {$quantos} processo".($quantos > 1 ? 's' : '') : ' processos')
                    .' '.$this->classes().' contra a parte'
                    .($quantos > 0 ? ', listados abaixo com número, classe, situação, juízo e posição da parte.' : '. Leia o documento anexo.'),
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

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '';
    }

    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
