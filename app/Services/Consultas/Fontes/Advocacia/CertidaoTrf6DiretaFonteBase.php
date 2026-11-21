<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Support\Documento;

/**
 * Caminho DIRETO da certidão do TRF6 (Justiça Federal de Minas Gerais): os dois portais do tribunal
 * pelo caminho próprio ({@see \App\Services\Consultas\Providers\RpaTrf6Provider}) em vez da revenda.
 * O cliente compra `certidao_trf6_civel`/`_criminal` e quem troca a instância é o
 * {@see \App\Services\Consultas\CaminhoDiretoResolver}, só com `pronta()`.
 *
 * 🔴 **A direta cobre MAIS que a revenda.** A revenda consulta só o portal do PJe; o TRF6 tem o
 * eproc num portal à parte, e a certidão de um não abrange o outro (os dois rodapés dizem). Aqui o
 * veredito junta os dois:
 *
 *   PJe \ eproc  │ negativa        consta          indisponível
 *   ─────────────┼──────────────────────────────────────────────
 *   negativa     │ Negativa        Positiva        INDETERMINADO
 *   consta       │ Positiva        Positiva        Positiva
 *   ilegível     │ INDETERMINADO   Positiva        INDETERMINADO
 *
 * "Consta" é o portal NÃO emitir a negativa pela internet e abrir pedido de análise manual — é assim
 * que o tribunal diz que há registro no nome. É também o que a revenda chama de Positiva
 * (`conseguiu_emitir_certidao_negativa: false`). Não se preenche o pedido de análise: seria ato
 * formal em nome do cliente.
 *
 * Sem validade: os 90 dias dos dois PDFs são do código de autenticidade, não da certidão.
 */
abstract class CertidaoTrf6DiretaFonteBase implements Fonte, FonteDocumentoOficialDaOrigem, FonteDocumentoVigente
{
    private const PORTAIS = ['pje' => 'PJe', 'eproc' => 'eproc'];

    /** `civel` | `criminal` — a chave do tipo nos dois portais. */
    abstract protected function tipo(): string;

    /** A chave VENDIDA de que esta é o caminho direto — o preço mora nela. */
    abstract protected function chaveVendida(): string;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rpa_trf6';
    }

    public function slug(): string
    {
        return 'trf6/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /** 🔴 O preço é do PRODUTO, não do caminho — lido da chave vendida. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chaveVendida(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas` + nó de RPA configurado. Tirar da lista
     * devolve a certidão à revenda sem deploy.
     */
    public function pronta(): bool
    {
        return (string) config('rpa.trf6.base_url', '') !== ''
            && app(\App\Services\Rpa\RpaClient::class)->configurado()
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->documento($alvo)), [11, 14], true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do TRF6 exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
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
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TRF6.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O TRF6 não emitiu a certidão. Isso não diz nada sobre existirem processos. Nada foi cobrado.',
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $folhas = ['pje' => (array) ($dados['pje'] ?? []), 'eproc' => (array) ($dados['eproc'] ?? [])];
        $situacoes = array_map(fn (array $f) => (string) ($f['situacao'] ?? ''), $folhas);
        $arquivo = filled($dados['arquivo_rpa'] ?? null) ? ['arquivo_rpa' => trim((string) $dados['arquivo_rpa'])] : [];
        $sistemas = $this->sistemas($folhas);
        $consultado = (string) ($dados['documento_consultado'] ?? '');

        // Folha em nome de outro documento não é apresentada como resultado.
        foreach ($folhas as $folha) {
            $naFolha = (string) ($folha['documento_certidao'] ?? '');
            if ($naFolha !== '' && $consultado !== '' && $naFolha !== $consultado) {
                return $this->bloco([
                    'status' => 'INDETERMINADO',
                    'status_consulta' => 'INDETERMINADO',
                    'sistemas' => $sistemas,
                    'mensagem' => 'O TRF6 devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
                ] + $arquivo);
            }
        }

        $comRegistro = array_keys(array_filter($situacoes, fn (string $s) => $s === 'consta'));

        if ($comRegistro !== []) {
            $onde = implode(' e no ', array_map(fn (string $p) => self::PORTAIS[$p], $comRegistro));

            return $this->bloco([
                'status' => 'Positiva',
                'sistemas' => $sistemas,
                // Sem número de certidão: o tribunal não emitiu nenhuma para este resultado. O número que
                // existir é da NEGATIVA da outra metade, e fica na linha dela em `sistemas`.
                'certidao_codigo' => null,
                'data_validade' => null,
                'comprovante' => null,
                'mensagem' => "A Justiça Federal da 6ª Região (MG) não emitiu a certidão negativa: há registro em nome da parte no {$onde}. "
                    .'A relação dos processos só sai por pedido de análise ao próprio tribunal.',
                // Sem `arquivo_rpa` de propósito: o único PDF que existe aqui é a NEGATIVA da outra
                // metade do tribunal, e anexá-la como comprovante de uma Positiva contradiz o card.
            ]);
        }

        if ($situacoes['pje'] === 'negativa' && $situacoes['eproc'] === 'negativa') {
            return $this->bloco([
                'status' => 'Negativa',
                'sistemas' => $sistemas,
                'certidao_codigo' => $folhas['pje']['numero'] ?? null,
                'certidao_codigo_eproc' => $folhas['eproc']['numero'] ?? null,
                'codigo_verificacao' => $folhas['pje']['codigo_validacao'] ?? null,
                'emissao_data' => $folhas['pje']['emissao_data'] ?? $folhas['eproc']['emissao_data'] ?? null,
                'data_validade' => null,
                'comprovante' => null,
                'mensagem' => 'A Justiça Federal da 6ª Região (MG) certificou que NÃO CONSTAM processos '
                    .match ($this->tipo()) {
                        'criminal' => 'criminais',
                        'eleitoral' => 'com potencial de gerar inelegibilidade',
                        default => 'cíveis',
                    }
                    .' contra a parte, nos dois sistemas do tribunal (PJe e eproc).',
            ] + $arquivo);
        }

        $faltou = implode(' e ', array_map(
            fn (string $p) => self::PORTAIS[$p],
            array_keys(array_filter($situacoes, fn (string $s) => $s !== 'negativa')),
        ));

        return $this->bloco([
            'status' => 'INDETERMINADO',
            'status_consulta' => 'INDETERMINADO',
            'sistemas' => $sistemas,
            'mensagem' => "O TRF6 não entregou a certidão do {$faltou}. Sem ela não dá para afirmar que nada consta — "
                .'isso não diz nada sobre existirem processos.',
        ] + $arquivo);
    }

    /**
     * Uma linha por portal, para o card: o que cada metade do tribunal respondeu.
     *
     * @param  array<string, array<string, mixed>>  $folhas
     * @return list<array<string, mixed>>
     */
    private function sistemas(array $folhas): array
    {
        $linhas = [];
        foreach (self::PORTAIS as $chave => $rotulo) {
            $f = $folhas[$chave];
            $linhas[] = array_filter([
                'sistema' => $rotulo,
                'situacao' => $f['situacao'] ?? 'indisponivel',
                'numero' => $f['numero'] ?? null,
                'codigo_validacao' => $f['codigo_validacao'] ?? null,
                'pedido_analise' => $f['pedido_id'] ?? null,
            ], fn ($v) => $v !== null);
        }

        return $linhas;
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
