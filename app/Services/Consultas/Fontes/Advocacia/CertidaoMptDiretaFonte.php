<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Mpt\CertidaoMptDocumento;
use App\Services\Consultas\Providers\MptCertidoesProvider;
use App\Support\Documento;

/**
 * Caminho DIRETO da certidão do MPT: o site da Procuradoria Regional em vez da revenda. O cliente
 * compra `certidao_mpt` e não sabe por onde saiu — quem troca a instância é o
 * {@see \App\Services\Consultas\CaminhoDiretoResolver}, e só com `pronta()`.
 *
 * Medido em 2026-09-28 (`MptCertidoesProvider`): HTTP + reCAPTCHA v2 comprado (~R$ 0,01–0,02 contra
 * R$ 0,22 da revenda). A UF do alvo escolhe a PRT, pela MESMA regra da {@see CertidaoMptFonte}.
 *
 * Diferença de propósito: **certidão em nome de OUTRO documento é INDETERMINADO**. A certidão
 * imprime o critério de pesquisa, e o que vale é o que ela certificou, conferido contra o consultado.
 * A certidão não declara validade, então `data_validade` fica nula — como na revenda.
 */
class CertidaoMptDiretaFonte implements Fonte
{
    public function chave(): string
    {
        return 'certidao_mpt_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'mpt_certidoes';
    }

    public function slug(): string
    {
        return 'mpt-certidoes/emitir';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA (mesma regra da
     * `certidao_stj_direta` e da `certidao_mpf_direta`).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_mpt', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas` + algum solver de captcha com chave. Fora
     * disso a revenda segue rodando — é também a saída de emergência sem deploy.
     */
    public function pronta(): bool
    {
        $solverComChave = trim((string) config('services.twocaptcha.key', '')) !== ''
            || trim((string) config('services.capsolver.key', '')) !== '';

        return $solverComChave
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true)
            && isset(MptCertidoesProvider::PRT_POR_UF[$this->ufDoAlvo($alvo)]);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF'
            ? 'A certidão do MPT exige a UF do domicílio — informe a UF na ficha deste CPF.'
            : 'A certidão do MPT exige a UF da sede — UF indisponível no cadastro deste CNPJ.';
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->documento($alvo), 'uf' => $this->ufDoAlvo($alvo)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao MPT.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O MPT não emitiu a certidão. Isso não diz nada sobre existirem procedimentos. Nada foi cobrado.',
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $veredito = $dados['veredito'] ?? null;
        $naCertidao = (string) ($dados['documento_certidao'] ?? '');
        $consultado = (string) ($dados['documento_consultado'] ?? '');
        $prt = $dados['prt'] ?? null;

        if ($veredito === null || ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado)) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $veredito === null
                    ? 'O MPT entregou um documento cujo resultado não pôde ser lido. Leia o documento anexo.'
                    : 'O MPT devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
                'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            ]);
        }

        $procedimentos = array_values((array) ($dados['procedimentos'] ?? []));
        $regional = is_int($prt) ? " da {$prt}ª Região" : '';

        return $this->bloco([
            'status' => $veredito === CertidaoMptDocumento::NEGATIVA ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            'data_validade' => null,
            'prt' => $prt,
            'procedimentos' => $procedimentos,
            'comprovante' => null,
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            'mensagem' => $veredito === CertidaoMptDocumento::NEGATIVA
                ? "A Procuradoria Regional do Trabalho{$regional} certificou que nada foi encontrado em nome da parte (notícias de fato, procedimentos preparatórios, inquéritos civis e procedimentos finalísticos, em andamento ou arquivados)."
                : "A Procuradoria Regional do Trabalho{$regional} certificou "
                    .(count($procedimentos) === 1 ? '1 procedimento' : (count($procedimentos) > 1 ? count($procedimentos).' procedimentos' : 'procedimentos'))
                    .' em nome da parte, em andamento ou arquivados'
                    .($procedimentos !== [] ? ', listados abaixo com classe, número, ano, situação e polo passivo.' : '. Leia o documento anexo.'),
        ]);
    }

    /** Mesma regra da {@see CertidaoMptFonte}: sede na PJ; domicílio (e, por último, nascimento) na PF. */
    private function ufDoAlvo(array $alvo): string
    {
        foreach (['uf', 'uf_domicilio', 'uf_nascimento'] as $campo) {
            $uf = strtoupper(trim((string) ($alvo[$campo] ?? '')));
            if ($uf !== '') {
                return $uf;
            }
        }

        return '';
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
