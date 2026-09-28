<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Mte\CertidaoMteDocumento;
use App\Support\Documento;

/**
 * Caminho DIRETO da Certidão de Débitos Trabalhistas do MTE: o eProcesso da SIT pela aba logada do
 * Chrome do login humano, em vez da revenda. O cliente compra `mte_certidao_debitos` e não sabe por
 * onde saiu — quem troca a instância é o {@see \App\Services\Consultas\CaminhoDiretoResolver}.
 *
 * Medido em 2026-09-28 (doc `docs/plataforma/rpa/mte-certidao.md`): login gov.br pelo e-CNPJ
 * (encadeamento, alvo `mte`), emissão para QUALQUER CPF/CNPJ, Turnstile invisível resolvido pela
 * própria página, ~14 s, R$ 0. PF e PJ, negativa e positiva — a positiva bateu com a da revenda.
 *
 * Diferenças de propósito em relação à {@see MteCertidaoDebitosFonte}:
 *  - **Veredito exige título e frase de acordo** ({@see CertidaoMteDocumento}); a revenda já
 *    chegou a trazer a flag de "negativa" numa certidão POSITIVA.
 *  - **Positiva lista os processos do anexo** (número, estabelecimento, situação, capitulação).
 *  - **Certidão em nome de OUTRO documento é INDETERMINADO.**
 *  - 🔴 **SEM FALLBACK** (decisão do dono, 2026-09-28): `pronta()` olha só a liberação. Sessão caída
 *    não devolve a venda à revenda paga — o provider responde `fatal`, sem cobrar.
 */
class MteCertidaoDebitosDiretaFonte implements Fonte, FonteDocumentoVigente
{
    public function chave(): string
    {
        return 'mte_certidao_debitos_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'mte_sit';
    }

    public function slug(): string
    {
        return 'mte/certidao-debitos';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. Zero aqui daria a certidão de
     * graça a todo plano no dia em que o caminho ligasse; gratuidade é decisão comercial e mora em
     * `fontes_inclusas` (mesma regra da `certidao_mpf_direta`).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.mte_certidao_debitos', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Só a liberação em `advocacia.fontes_publicas_liberadas`. De propósito NÃO olha o atendente:
     * se olhasse, sessão caída trocaria de volta para a revenda paga — o fallback que o dono recusou.
     * Tirar da lista é a saída de emergência sem deploy.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do MTE exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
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
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao MTE.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O MTE não emitiu a certidão. Isso não diz nada sobre existirem débitos. Nada foi cobrado.',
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
                    ? 'O MTE entregou um documento cujo veredito não pôde ser lido. Leia o documento anexo.'
                    : 'O MTE devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
            ] + $arquivo);
        }

        $processos = array_values((array) ($dados['processos'] ?? []));
        $quantos = count($processos);

        return $this->bloco([
            'status' => $veredito === CertidaoMteDocumento::NEGATIVA ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['codigo'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            // O documento não declara prazo: "refletirá sempre a última situação" (Portaria MTP 667/2021).
            'data_validade' => null,
            'processos' => $processos,
            'comprovante' => null,
            'mensagem' => $veredito === CertidaoMteDocumento::NEGATIVA
                ? 'A Secretaria de Inspeção do Trabalho certificou que NÃO CONSTAM débitos decorrentes de autuações da fiscalização do trabalho.'
                : 'A Secretaria de Inspeção do Trabalho certificou que CONSTAM débitos decorrentes de autuações'
                    .($quantos === 1 ? ', em 1 processo listado abaixo.' : ($quantos > 1 ? ", em {$quantos} processos listados abaixo." : '. Leia o documento anexo.')),
        ] + $arquivo);
    }

    /**
     * Onde o atendente deixou o PDF, relativo a `storage/app` (começa em `rpa/`). O job adota o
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
