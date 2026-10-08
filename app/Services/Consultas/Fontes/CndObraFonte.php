<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Rpa\RpaClient;
use App\Support\Cno;
use Illuminate\Support\Facades\Cache;

/**
 * Certidão de Regularidade Fiscal de OBRA (CNO) — emitida direto na Receita por robô próprio,
 * R$ 0 de provedor.
 *
 * É a linha **A52** do Anexo I do checklist de imóvel urbano do cliente
 * (`docs/verticais/imobiliaria/anexo-imovel-sp.md`): a certidão que prova que a obra não tem débito
 * previdenciário. Numa compra e venda ela importa pelo mesmo motivo do IPTU — a contribuição da
 * obra acompanha o imóvel, e quem compra herda a dívida de quem construiu.
 *
 * 🟢 **Não é robô novo.** Sai da MESMA SPA que a `cnd_federal_direta` já vence: rota `#/home/cno`,
 * o mesmo `input[name=niContribuinte]`, o mesmo hCaptcha, a mesma ordem consultar-antes-de-emitir e
 * o mesmo download do PDF em base64. A diferença inteira cabe em três linhas de contrato —
 * `tipoContribuinte: 'OBRA'`, `tipoContribuinteEnum: 'CNO'` e o campo `identificadorAfericao` —
 * lidas no bundle da própria origem em 2026-09-09. Contrato:
 * `docs/provedores/receita-federal/cnd-federal.md` § "A MESMA SPA emite CERTIDÃO DE OBRA".
 *
 * 🔴 **Diferente da `cnd_federal_direta`, esta é PRODUTO, não caminho.** Aquela é uma instância de
 * execução da `cnd_federal` e por isso fica fora da vitrine (o cliente compra "CND Federal" e não
 * escolhe por onde ela sai). Esta não tem gêmea paga em provedor nenhum: se não aparecer no
 * catálogo, não existe para quem compra.
 *
 * 🔴 **A ENTRADA é a obra, não o consulente.** O alvo do lote continua sendo o CPF/CNPJ de quem
 * consulta; quem endereça a consulta é o par CNO + aferição, exatamente como o SQL endereça as
 * fontes do GeoSampa. Sem o CNO a fonte fica INDISPONÍVEL — não chama a origem e não cobra.
 *
 * ⚠️ **Nós NÃO derivamos o CNO.** Ele não sai do SQL do IPTU, nem da matrícula, nem do CNPJ do
 * incorporador: quem o tem é o cliente, como o número do IPTU no portal da Prefeitura. O campo
 * nasce em branco na tela e o DV é conferido antes de qualquer corrida de robô.
 *
 * ⚠️ **CONSULTAR É EMITIR.** Quando não há certidão válida no período, a origem emite uma nova —
 * documento real, com código de autenticidade. Não existe dry-run neste caminho.
 *
 * 🔴 **Sem PDF não há veredito.** Captcha recusado, cadência da origem ou timeout devolvem
 * `INDETERMINADO` e estornam; `NaoCadastrado` e `AfericaoCancelada` são recusa do identificador
 * informado. Nenhum deles é "a obra deve" — o bug do `certidao_tcu` (2026-07-29) foi exatamente
 * transformar ausência de resposta em acusação.
 */
class CndObraFonte implements Fonte, FonteDocumentoVigente
{
    public function __construct(private ?RpaClient $rpa = null) {}

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }

    /** Teto de tentativas de captcha — mesmo número da CND Federal: é o MESMO captcha. */
    private function teto(): int
    {
        return (int) config('rpa.cnd_federal.teto_tentativas', 6);
    }

    public function chave(): string
    {
        return 'cnd_obra';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rfb_certidoes';
    }

    public function slug(): string
    {
        return 'receita-federal/certidoes';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            // 🔴 O `ni` da chamada é o CNO, não o documento do alvo — é a obra que se consulta.
            'ni' => Cno::normalizar($this->cno($alvo)),
            'tipo' => 'OBRA',
            'afericao' => Cno::afericao($alvo['afericao'] ?? null),
            'teto' => $this->teto(),
        ];
    }

    /**
     * Serve aos dois: quem consulta pode ser o comprador pessoa física ou a incorporadora.
     *
     * A obra não tem "tipo de pessoa" — o filtro aqui é sobre o CONSULENTE, e nenhum dos dois é
     * barrado pela origem.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** A certidão traz validade explícita, como a CND Federal. */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /**
     * Origem gratuita, trabalho nosso — o mesmo argumento da família GeoSampa e da CETESB.
     *
     * ⚠️ Não segue o R$ 0,40 da `cnd_federal_direta` de propósito: aquele preço é ANCORADO na
     * revenda InfoSimples da mesma certidão (o cliente compra "CND Federal", que tem preço de
     * mercado). A certidão de obra não é revendida por provedor nenhum — não existe âncora, e o
     * que se cobra é a consulta pronta: normalizada, com comprovante arquivado e procedência.
     * Editável sem deploy por `CONSULTA_CREDITOS_CND_OBRA`.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_obra', 1.00);
    }

    /**
     * Três gates, e os três valem: liberação de produto, RPA configurado e o nó de fato VIVO.
     *
     * O nó é o mesmo da CND Federal (amd64, alcançado por túnel SSH) e a razão de sondá-lo é a
     * mesma: o timeout desta chamada é de minutos, e um nó morto penduraria a fila inteira antes de
     * desistir. Ver o docblock de `CndFederalDiretaFonte::noRespondendo()`.
     */
    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        ) && $this->rpa()->configurado()
          && $this->noRespondendo();
    }

    /** Cacheado por 60 s, como na CND Federal — a pergunta é feita por fonte, por alvo, por lote. */
    private function noRespondendo(): bool
    {
        return (bool) Cache::remember('cnd_federal_direta:no_vivo', 60, function () {
            $saude = $this->rpa()->saude();

            // Int e não bool: `remember` não guarda `false` de forma útil em todo driver, e a
            // sondagem viraria uma chamada por consulta no dia em que o nó caísse.
            // Ver memory `feedback-cache-remember-nao-guarda-null`.
            return ($saude['ok'] ?? false) ? 1 : 0;
        });
    }

    /**
     * Só é aplicável com um CNO que passe no DV — e o DV é conferido AQUI, antes de custar.
     *
     * A obra existe no país inteiro (o CNO é cadastro federal), então não há recorte de UF: quem
     * decide é ter ou não o número.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return Cno::valido($this->cno($alvo));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->cno($alvo) === '') {
            return 'A Certidão de Obra precisa do número do CNO (Cadastro Nacional de Obras). '
                .'Ele não sai do SQL do IPTU nem da matrícula — quem o tem é o responsável pela obra.';
        }

        return 'O CNO informado não passou no dígito verificador. Confira o número: '
            .'a Receita recusaria a consulta com a mesma checagem.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            return $this->bloco([
                'status' => $this->veredito($raw),
                // Formatado só quando veio: `formatar('')` devolveria string vazia, que o
                // `array_filter` abaixo mantém (ele corta `null`, não `''`) e a tela pintaria um
                // rótulo "CNO" sem número.
                'cno' => $this->texto($raw, 'cno') !== null ? Cno::formatar($raw['cno']) : null,
                'afericao' => $this->texto($raw, 'afericao'),
                'certidao_codigo' => $this->texto($raw, 'certidao_codigo'),
                'emissao_data' => $this->texto($raw, 'emissao_data'),
                'data_validade' => $this->texto($raw, 'data_validade'),
                'mensagem' => $this->texto($raw, 'mensagem'),
                'nome' => $this->texto($raw, 'nome'),
                'situacao' => $this->texto($raw, 'situacao'),
                // `segunda-via` = a certidão já existia · `emissao` = criamos uma nova na Receita.
                'via' => $this->texto($raw, 'via'),
                'tentativas_captcha' => isset($raw['tentativas']) ? (int) $raw['tentativas'] : null,
                // Lido e APAGADO pelo job depois de arquivar o PDF — nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['pdf'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // `SemDireitoCertidao` / `SituacaoCadastralImpeditiva`: a origem se recusou a emitir. É
        // resposta definitiva DELA — e mesmo assim jamais "a obra tem débito".
        if ($status === 'indeterminado') {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A Receita Federal não conseguiu emitir a certidão desta obra pela Internet.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // 🔴 Identificador recusado (`NaoCadastrado`, `AfericaoCancelada`). O bloco existe para o
        // card DIZER isso: sem ele a fonte sumiria da tela e o cliente concluiria que o produto não
        // funcionou — o defeito do lote 564 na CND Federal, que custou uma correção inteira.
        if ($status === 'erro_participante') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A Receita Federal recusou o CNO informado.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // `retry` PRODUZ BLOCO, e o status continua `retry` de propósito: é ele que ESTORNA. O
        // bloco resolve a visibilidade, o status resolve o dinheiro — são coisas separadas.
        if ($status === 'retry') {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A emissão direta na Receita não concluiu desta vez. Nada foi cobrado — tente novamente em alguns minutos.',
                'tentativas_captcha' => isset($raw['_tentativas']) ? (int) $raw['_tentativas'] : null,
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

    /**
     * Sem documento não há veredito — a mesma regra dura da CND Federal.
     *
     * Com documento, o tipo vai como a ORIGEM declarou (`Negativa`, `Positiva com efeitos de
     * negativa`, `Positiva`): colapsar os três em dois apagaria o débito com exigibilidade
     * suspensa, que é justamente o que muda a negociação de uma obra.
     */
    private function veredito(array $raw): string
    {
        $temDocumento = filled($raw['pdf'] ?? null) || filled($raw['certidao_codigo'] ?? null);

        if (! $temDocumento) {
            return 'INDETERMINADO';
        }

        return $this->texto($raw, 'tipo') ?? 'Negativa';
    }

    private function texto(array $raw, string $chave): ?string
    {
        $valor = trim((string) ($raw[$chave] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    /** O CNO vem do alvo, nunca do documento do consulente. */
    private function cno(array $alvo): string
    {
        return Cno::normalizar((string) ($alvo['cno'] ?? ''));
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
