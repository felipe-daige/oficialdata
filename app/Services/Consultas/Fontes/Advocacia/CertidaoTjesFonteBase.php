<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Fontes\Concerns\VereditoNadaConsta;
use App\Support\Documento;
use Illuminate\Support\Carbon;

/**
 * Certidão Negativa de Nada Consta do **TJES** — base comum dos graus e naturezas.
 *
 * 🔴 **Gratuita na origem, robô próprio, R$ 0 de provedor e SEM captcha** (medido 2026-11-05).
 * O único custo é banda do proxy residencial: o ES devolve `403` para o IP do datacenter, e abre
 * apenas com **Chrome honesto mais saída residencial**, as duas metades juntas. Contrato, provas e
 * números de certidão: `docs/provedores/tjes/README.md` e `docs/provedores/tjes/smokes.md`.
 *
 * ⚠️ **A certidão do TJES só se pronuncia no NEGATIVO.** O portal emite "NADA CONSTA" ou recusa a
 * emissão (inclusive por homonímia). Por isso o veredito sai do texto pelo mesmo trait das demais
 * certidões: sem a frase é `INDETERMINADO`, nunca "Positiva" — recusa de emissão não é acusação.
 *
 * ⚠️ A origem **não serve PDF**: a tela de resultado só oferece `window.print()`. O papel é
 * impresso pelo nosso nó e adotado pelo `ProcessarConsultaJob`, como no MPSP.
 *
 * 🔴 Bases que o próprio documento declara ter consultado: **E-Jud, SIEP, PROJUDI e PJe-1G**.
 * Não é o acervo do PJe 2º grau nem o SEEU — quem quer o 2º grau compra as chaves de 2ª instância.
 */
abstract class CertidaoTjesFonteBase implements Fonte, FonteDocumentoVigente
{
    use VereditoNadaConsta;

    /** `1` = Fóruns (1ª instância) · `2` = Tribunal (2ª instância). */
    abstract protected function instancia(): string;

    /** Código da natureza no portal (`99`, `1`, `5`, …). */
    abstract protected function natureza(): string;

    public function provider(): string
    {
        return 'rpa_tjes';
    }

    /** Identifica o serviço; não é endpoint de origem (quem navega é o robô). */
    public function slug(): string
    {
        return 'tjes/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    /**
     * Gate de lançamento. O `base_url` do nó entra na conta porque sem ele a chamada cai no nó
     * comum, que **não tem** a rota: a fonte fica indisponível sem cobrar, em vez de falhar.
     */
    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && filled(config('rpa.token'))
            && filled(config('rpa.tjes.base_url'));
    }

    /**
     * 🔴 PF exige **nome da mãe**, e a checagem é aqui porque a origem só reclama DEPOIS de a
     * navegação ter saído: sem o campo, o pedido volta no próprio formulário e a banda do proxy já
     * foi gasta. PJ precisa de razão social.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if ($this->nomeDe($alvo) === '' || $this->documentoDe($alvo) === '') {
            return false;
        }

        return ! $this->ehPf($alvo) || trim((string) ($alvo['nome_mae'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->ehPf($alvo) && trim((string) ($alvo['nome_mae'] ?? '')) === '') {
            return 'A certidão do TJES exige o nome da mãe do consultado, que não veio no cadastro '
                .'deste CPF. Preencha o campo na ficha e peça de novo. Nada foi cobrado.';
        }

        return 'A certidão do TJES exige o nome completo (ou a razão social) e o documento do '
            .'consultado, que não vieram no cadastro. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        return array_filter([
            'pessoa' => $this->ehPf($alvo) ? 'PF' : 'PJ',
            'documento' => $this->documentoDe($alvo),
            'nome' => $this->nomeDe($alvo),
            'instancia' => $this->instancia(),
            'natureza' => $this->natureza(),
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')) ?: null,
            'nome_pai' => trim((string) ($alvo['nome_pai'] ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return [];
        }

        if (($raw['impedimento'] ?? false) === true) {
            return [$this->chave() => $this->blocoImpedimento($raw)];
        }

        $texto = (string) ($raw['texto'] ?? '');
        $veredito = $this->vereditoNadaConsta($raw['nada_consta'] ?? null, $texto);
        $arquivo = trim((string) ($raw['arquivo_rpa'] ?? ''));
        $emissao = $this->apenasData($raw['emitida_em'] ?? null);

        return [
            $this->chave() => [
                'status' => $veredito,
                'nada_consta' => $veredito === 'Negativa',
                'certidao_codigo' => $raw['certidao_numero'] ?? null,
                'emissao_data' => $emissao,
                'data_validade' => $this->validade($emissao, $raw),
                'instancia' => (string) ($raw['instancia'] ?? $this->instancia()) === '2'
                    ? '2ª instância (Tribunal)'
                    : '1ª instância (Fóruns)',
                'natureza' => $raw['natureza_rotulo'] ?? null,
                'nome' => $raw['nome'] ?? null,
                'arquivo_rpa' => $arquivo !== '' ? $arquivo : null,
                'arquivo_path' => null,
                'mensagem' => $veredito === 'INDETERMINADO'
                    ? 'O TJES respondeu, mas o documento não afirma "nada consta". Abra o PDF em '
                        .'Meus Arquivos: recusa de emissão (inclusive por homonímia) não significa '
                        .'que existe processo.'
                    : null,
            ],
        ];
    }

    /**
     * 🔴 **O "positivo" do TJES é o IMPEDIMENTO**, e ele vem SEM PDF: o portal recusa a emissão
     * online quando acha registros, e diz quantos (medido em 2026-11-05: 26 processos para um CNPJ
     * que o DJEN mostra como parte em processo do ES).
     *
     * ⚠️ `Positiva` **só com a contagem**. Sem o número, o impedimento pode ser identificação fraca
     * — a própria tela pede para "revisar os dados informados" — e aí o veredito é `INDETERMINADO`,
     * nunca acusação. A contagem é o que diferencia "achou registros" de "não consegui decidir".
     *
     * ⚠️ Não há documento, então nada vai para `certidoes` nem para o alerta de vencimento: o que o
     * cliente recebe é o fato e o caminho (pedido presencial ou com mais dados de identificação).
     */
    protected function blocoImpedimento(array $raw): array
    {
        $processos = (int) ($raw['processos_encontrados'] ?? 0);
        $daOrigem = trim((string) ($raw['mensagem_origem'] ?? ''));

        return [
            'status' => $processos > 0 ? 'Positiva' : 'INDETERMINADO',
            'nada_consta' => false,
            'impedimento' => true,
            'processos_encontrados' => $processos > 0 ? $processos : null,
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            'instancia' => (string) ($raw['instancia'] ?? $this->instancia()) === '2'
                ? '2ª instância (Tribunal)'
                : '1ª instância (Fóruns)',
            'natureza' => $raw['natureza_rotulo'] ?? null,
            'nome' => $raw['nome'] ?? null,
            'arquivo_rpa' => null,
            'arquivo_path' => null,
            'mensagem' => ($daOrigem !== '' ? $daOrigem.' ' : '')
                .($processos > 0
                    ? 'O TJES não emite a certidão negativa online nesse caso: há registros a verificar. '
                        .'A certidão com teor positivo é pedida no balcão do tribunal.'
                    : 'O TJES não emitiu a certidão online e não informou quantos registros encontrou — '
                        .'pode ser identificação insuficiente. Confira os dados e, se persistir, peça no balcão.'),
        ];
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    /** ⚠️ Só registra o que TEM arquivo: sem PDF não há documento vigente para o alerta contar. */
    public function blocoCertidao(array $bloco): array
    {
        if (blank($bloco['arquivo_path'] ?? null)) {
            return [];
        }

        return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
    }

    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * A validade é a que o PRÓPRIO documento diz — o portal imprime "Válida até" e "Validade 30
     * DIAS" (art. 467 do Código de Normas da Corregedoria). Prazo fixo no código envelheceria no
     * dia de uma resolução nova, e o alerta de vencimento avisaria na data errada.
     */
    protected function validade(?string $emissao, array $raw): ?string
    {
        if (filled($raw['validade_ate'] ?? null)) {
            return $this->apenasData($raw['validade_ate']);
        }

        $dias = (int) ($raw['validade_dias'] ?? 0);

        return $emissao !== null && $dias > 0 ? Carbon::parse($emissao)->addDays($dias)->toDateString() : null;
    }

    protected function ehPf(array $alvo): bool
    {
        return Documento::ehCpf($this->documentoDe($alvo));
    }

    protected function nomeDe(array $alvo): string
    {
        return trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));
    }

    protected function documentoDe(array $alvo): string
    {
        return (string) Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    protected function apenasData(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $valor, $m) ? $m[1] : null;
    }
}
