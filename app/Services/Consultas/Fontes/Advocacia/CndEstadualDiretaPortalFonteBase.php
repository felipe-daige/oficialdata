<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Support\CertidaoBadge;

/**
 * A `cnd_estadual` emitida DIRETO no portal público de UMA UF — o que toda UF nova tem em comum.
 *
 * 🔴 **É a própria `cnd_estadual`, com outro provider.** A `cnd_estadual_direta_mg` tem chave
 * própria e ocupa o par `cnd_estadual` em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`, que é 1:1 e é
 * lido ao contrário (preço, card único, estorno, renovação). Uma segunda direta com chave própria
 * para a mesma vendida quebraria esse par em uma dúzia de lugares. Aqui a chave continua
 * `cnd_estadual` (o bloco grava onde a tela, o preço e o multi-UF já leem) e só o `provider()` muda.
 * Por isso estas classes NÃO entram no `FonteRegistry`: quem as devolve é o
 * `CaminhoDiretoResolver::efetiva()`, para o alvo daquela UF, quando liberadas.
 *
 * 🔴 **CONSULTAR É EMITIR.** Cada pedido gera certidão real com número e autenticação novos.
 *
 * 🔴 **Os três desfechos são obrigatórios** e vivem aqui, não em cada UF: documento, **restrita ao
 * contribuinte** e repetir. O restritivo NUNCA vira débito nem veredito negativo — é o erro que o
 * `certidao_tcu` cometeu em 2026-07-29, acusando todo alvo de uma fonte paga.
 *
 * Nasceu em 2026-10-30 com GO e BA, as duas primeiras UFs de HTTP puro depois do RS. ⚠️ Dívida
 * conhecida e deliberada: a [`CndEstadualDiretaRsFonte`](CndEstadualDiretaRsFonte.php) é a mesma
 * forma escrita antes desta base e segue em pé sozinha — migrar quando ela precisar de mudança, não
 * para fazer número (`docs/provedores/sefaz-estaduais/caminho-proprio.md`).
 *
 * Cada UF declara: `UF`, `GATE` (token em `advocacia.fontes_publicas_liberadas`), `provider()`,
 * `slug()`, o nome do órgão e o do estado.
 */
abstract class CndEstadualDiretaPortalFonteBase implements Fonte, FonteDocumentoVigente
{
    /** @var string Sigla da UF atendida — o resolver só troca a instância quando o alvo casa. */
    public const UF = '';

    /** @var string Token de liberação — não é chave de fonte registrada, ver o docblock da classe. */
    public const GATE = '';

    abstract public function provider(): string;

    abstract public function slug(): string;

    /** Como o órgão se chama nas frases ao cliente: "SEFAZ-GO". */
    abstract protected function orgao(): string;

    /** O estado por extenso, para a frase do veredito. */
    abstract protected function estado(): string;

    public function chave(): string
    {
        return 'cnd_estadual';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $documento = $this->documento($alvo);

        return array_filter([
            'documento' => $documento,
            'tipo' => strlen($documento) === 11 ? 'cpf' : 'cnpj',
            'inscricao_estadual' => trim((string) ($alvo['inscricao_estadual'] ?? '')) ?: null,
        ], fn ($v) => $v !== null);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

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
        return static::GATE !== ''
            && in_array(static::GATE, (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->documento($alvo) !== ''
            && strtoupper(trim((string) ($alvo['uf'] ?? ''))) === static::UF;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->documento($alvo) === '') {
            return 'A CND estadual precisa do CNPJ ou CPF do consultado.';
        }

        return 'A emissão direta no portal da '.$this->orgao().' atende apenas '.$this->estado().'.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso' && ($raw['restrita_contribuinte'] ?? false) === true) {
            return $this->bloco([
                'status' => CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE,
                'uf' => static::UF,
                'mensagem' => $this->mensagemRestrita($raw),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'sucesso') {
            return $this->bloco([
                'status' => $this->veredito($raw),
                'uf' => static::UF,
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

    /** Situação escrita no documento → vocabulário do `CertidaoRegistro`. Ilegível vira INDETERMINADO. */
    protected function veredito(array $raw): string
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

    protected function frase(array $raw): string
    {
        $orgao = $this->orgao();
        $abrangencia = $this->abrangencia() === '' ? '' : ' '.$this->abrangencia();

        return match ($this->veredito($raw)) {
            'Negativa' => 'Certidão negativa da '.$orgao.': nada consta na Receita Estadual '
                .$this->estadoRegido().'.'.$abrangencia,
            'Positiva com efeito de negativa' => 'Certidão positiva com efeito de negativa da '.$orgao.'.',
            'Positiva' => 'Certidão positiva da '.$orgao.': constam débitos ou pendências na Receita Estadual.',
            default => 'A '.$orgao.' emitiu a certidão, mas a situação não foi lida. O documento está anexado.',
        };
    }

    /** O nome do estado com a preposição certa ("de Goiás", "da Bahia") — a frase vai ao cliente. */
    protected function estadoRegido(): string
    {
        return 'de '.$this->estado();
    }

    /** O que o documento declara cobrir, quando MEDIDO no documento real. */
    protected function abrangencia(): string
    {
        return '';
    }

    /**
     * 🔴 A frase do terceiro desfecho. Diz que a origem respondeu SOBRE o alvo e não entregou o
     * documento a terceiro — e não afirma débito, porque a origem não afirmou.
     */
    protected function mensagemRestrita(array $raw): string
    {
        $mensagem = 'A '.$this->orgao().' não entrega esta certidão a terceiros: ela não é negativa '
            .'e só sai para o próprio contribuinte.';

        $origem = trim((string) ($raw['mensagem_origem'] ?? ''));

        return $origem === '' ? $mensagem : $mensagem.' A origem respondeu: "'.$origem.'".';
    }

    protected function texto(array $raw, string $chave): ?string
    {
        $valor = trim((string) ($raw[$chave] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    protected function documento(array $alvo): string
    {
        return preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '';
    }

    /** @return array<string, mixed> */
    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
