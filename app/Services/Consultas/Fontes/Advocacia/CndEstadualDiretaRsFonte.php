<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Support\CertidaoBadge;

/**
 * CND estadual do RIO GRANDE DO SUL emitida DIRETO no portal público da SEFAZ-RS (CSF).
 *
 * 🔴 **É a própria `cnd_estadual`, com outro provider — de propósito, diferente da de MG.** A
 * `cnd_estadual_direta_mg` tem chave própria e ocupa o par `cnd_estadual` em
 * `CaminhoDiretoResolver::CAMINHOS_DIRETOS`, que é 1:1 e é lido ao contrário (preço, card único,
 * estorno, renovação). Uma segunda direta para a mesma vendida quebraria esse par em uma dúzia de
 * lugares. Aqui a chave continua `cnd_estadual` (o bloco grava onde a tela, o preço e o
 * multi-UF já leem) e só o `provider()` muda — o mesmo desenho do CRF FGTS por robô próprio.
 * Por isso a classe NÃO entra no `FonteRegistry`: quem a devolve é o `CaminhoDiretoResolver`,
 * para alvo do RS, quando liberada.
 *
 * 🔴 **CONSULTAR É EMITIR.** Cada pedido gera certidão real com número e autenticação novos.
 *
 * Gate: `cnd_estadual_direta_rs` em `advocacia.fontes_publicas_liberadas`. Sem ele o RS segue pela
 * InfoSimples. Contrato: `docs/provedores/sefaz-rs/certidao-situacao-fiscal.md`.
 */
class CndEstadualDiretaRsFonte implements Fonte, FonteDocumentoVigente
{
    public const UF = 'RS';

    /** Token de liberação — não é chave de fonte registrada, ver o docblock da classe. */
    public const GATE = 'cnd_estadual_direta_rs';

    public function chave(): string
    {
        return 'cnd_estadual';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'sefaz_rs_csf';
    }

    public function slug(): string
    {
        return 'sefaz-rs/csf';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $documento = $this->documento($alvo);

        return [
            'documento' => $documento,
            'tipo' => strlen($documento) === 11 ? 'cpf' : 'cnpj',
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** A CSF traz "Esta certidão é válida até dd/mm/aaaa" (medido: emissão + 59 dias). */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** Mesmo custo da vendida: o cliente comprou `cnd_estadual`, e o preço sai dela. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_estadual', 0.40);
    }

    public function pronta(): bool
    {
        return in_array(self::GATE, (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->documento($alvo) !== ''
            && strtoupper(trim((string) ($alvo['uf'] ?? ''))) === self::UF;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->documento($alvo) === '') {
            return 'A CND estadual precisa do CNPJ ou CPF do consultado.';
        }

        return 'A emissão direta no portal da SEFAZ-RS atende apenas o Rio Grande do Sul.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso' && ($raw['restrita_contribuinte'] ?? false) === true) {
            return $this->bloco([
                'status' => CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE,
                'uf' => self::UF,
                'mensagem' => 'A SEFAZ-RS não entrega esta certidão a terceiros: ela não é negativa '
                    .'(é positiva ou positiva com efeito de negativa) e só sai para o próprio contribuinte, '
                    .'pelo Portal e-CAC da Receita Estadual.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'sucesso') {
            return $this->bloco([
                'status' => $this->veredito($raw),
                'uf' => self::UF,
                'certidao_codigo' => $this->texto($raw, 'certidao_codigo'),
                'autenticacao' => $this->texto($raw, 'autenticacao'),
                'emissao_data' => $this->texto($raw, 'data_emissao'),
                'data_validade' => $this->texto($raw, 'data_validade'),
                'mensagem' => $this->frase($raw),
                // Lido e APAGADO pelo job depois de arquivar o PDF — nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['certidao_pdf_base64'] ?? null,
                'comprovante_sha256' => $raw['certidao_pdf_sha256'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /** Situação escrita no PDF → vocabulário do `CertidaoRegistro`. Ilegível vira INDETERMINADO. */
    private function veredito(array $raw): string
    {
        $situacao = mb_strtoupper(trim((string) ($raw['situacao'] ?? '')));

        return match (true) {
            $situacao === '' => 'INDETERMINADO',
            str_contains($situacao, 'EFEITO') => 'Positiva com efeito de negativa',
            str_contains($situacao, 'NEGATIVA') => 'Negativa',
            str_contains($situacao, 'POSITIVA') => 'Positiva',
            default => 'INDETERMINADO',
        };
    }

    private function frase(array $raw): string
    {
        return match ($this->veredito($raw)) {
            'Negativa' => 'Certidão negativa da SEFAZ-RS: nada consta na Receita Estadual do Rio Grande do Sul. '
                .'Vale para todos os estabelecimentos do CNPJ base.',
            'Positiva com efeito de negativa' => 'Certidão positiva com efeito de negativa da SEFAZ-RS.',
            'Positiva' => 'Certidão positiva da SEFAZ-RS: constam débitos ou pendências na Receita Estadual.',
            default => 'A SEFAZ-RS emitiu a certidão, mas a situação não foi lida. O documento está anexado.',
        };
    }

    private function texto(array $raw, string $chave): ?string
    {
        $valor = trim((string) ($raw[$chave] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    private function documento(array $alvo): string
    {
        return preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '';
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
