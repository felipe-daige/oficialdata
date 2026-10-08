<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Cache;

/**
 * CND Federal (RFB/PGFN) emitida DIRETO na Receita, por robô próprio — R$ 0 de provedor.
 *
 * **Mesmo desenho da `cnd_estadual_direta_mg` e da `cnd_municipal_direta`:** não é produto novo, é
 * CAMINHO DE EXECUÇÃO da `cnd_federal`. O cliente compra "CND Federal" e não precisa saber por onde
 * ela saiu; quem troca a instância é o `ProcessarConsultaJob`. Por isso fica FORA da vitrine.
 *
 * 🔴 **A diferença que muda tudo em relação às outras diretas: aqui a porta é PROBABILÍSTICA.**
 * O hCaptcha da origem decide por pontuação de risco. O robô retenta; retentar é grátis; e depois
 * da porta não há mais captcha — listagem, 2ª via e emissão saem só com o cookie.
 *
 * 🔴 **O nó de RPA precisa de Google Chrome em amd64.** Não é preferência: com o chromium do Debian
 * em arm64 o placar medido é **0/120**; com o `.deb` oficial do Google em amd64, **8/10**. Caíram,
 * uma a uma, todas as outras hipóteses (perfil, egresso, marca, GPU, histórico de perfil e o próprio
 * disfarce) — sobrou o binário, e o Google não publica Chrome para Linux arm64. Em contêiner arm64
 * esta fonte não entrega, e é por isso que `pronta()` exige liberação explícita.
 * ✅ **Satisfeito desde 2026-09-06**: a produção é `x86_64` e o `oficialdata-rpa-1` traz
 * `google-chrome` 153 amd64 no próprio contêiner (conferido 2026-09-10) — o nó separado por túnel
 * SSH deixou de ser necessário. Medições: `docs/provedores/receita-federal/cnd-federal.md`.
 *
 * 🔴 **A ordem é CONSULTAR primeiro, emitir só se não houver certidão válida no período.** A
 * emissão nova pode devolver `SemDireitoCertidao` num alvo que TEM certidão publicada e legível
 * pela 2ª via — medido em 2026-09-03. Emitir primeiro perderia o documento que já existe.
 *
 * 🔴 **`pronta()` é conservadora de propósito: esta fonte NÃO substitui a paga por padrão.** A
 * `CndFederalFonte` do provedor entrega hoje, em segundos, por R$ 0,30. Esta entrega de graça, em
 * dezenas de minutos, e às vezes não entrega. Trocar sem gate seria piorar a experiência para
 * economizar centavos — a troca só faz sentido onde o volume justifica, e essa é decisão de
 * produto, não do código. Gate: `advocacia.fontes_publicas_liberadas`.
 *
 * 🔴 **Falha de captcha NUNCA vira veredito nem cobrança.** `023` significa "não consegui entrar",
 * e não "o contribuinte tem débito". Por isso `normalizar()` devolve `INDETERMINADO` e o job
 * retenta pela fonte paga — a mesma semântica que o `611` já tem na fonte do provedor
 * (regra dura registrada no CLAUDE.md).
 *
 * ⚠️ **CONSULTAR É EMITIR.** Cada execução bem-sucedida gera uma certidão real na Receita, com
 * código de autenticidade e 180 dias de validade. Não existe dry-run neste caminho.
 */
class CndFederalDiretaFonte implements Fonte, FonteDocumentoVigente
{
    /**
     * Teto de tentativas de captcha por execução — da config, porque ele tem de andar junto com
     * `rpa.cnd_federal.timeout`. Cada volta custa ~25 s + espera, e tentativa que não cabe no
     * timeout da chamada não acontece: só faz a fonte demorar mais para desistir.
     */
    private function teto(): int
    {
        return (int) config('rpa.cnd_federal.teto_tentativas', 6);
    }

    public function __construct(private ?RpaClient $rpa = null) {}

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }

    public function chave(): string
    {
        return 'cnd_federal_direta';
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
        $documento = $this->documento($alvo);

        return array_filter([
            'ni' => $documento,
            'tipo' => strlen($documento) === 11 ? 'PF' : 'PJ',
            // A origem exige nascimento para PF — mesma regra que a fonte paga já aplica.
            'nascimento' => $this->nascimento($alvo),
            'teto' => $this->teto(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** A CND traz "Validade" explícita — 180 dias a partir da emissão. */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /**
     * 🔴 O MESMO preço da `cnd_federal` do provedor — o preço é do PRODUTO, não do caminho.
     *
     * O cliente compra "CND Federal", recebe a mesma certidão com o mesmo código de autenticidade,
     * e não escolhe (nem sabe) por onde ela saiu. Declarar zero aqui confundiria "não temos custo"
     * com "não cobramos": ligar o caminho direto daria a fonte de graça para todo mundo, inclusive
     * o plano de entrada, e a receita sumiria junto com o custo.
     *
     * ⚠️ Gratuidade é decisão COMERCIAL e mora em `SubscriptionPlan.capabilities.fontes_inclusas`
     * (Corporativo), pela chave `cnd_federal` — auditável, editável sem deploy e some junto com o
     * plano. Ver `FontesInclusasResolver`, cujo docblock registra por que zerar o preço da
     * categoria para dar UMA fonte de brinde daria todas.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_federal_direta', 0.40);
    }

    /**
     * Dois gates, e os dois têm de estar de pé: a liberação de produto e o contêiner de RPA.
     *
     * Sem o RPA configurado a fonte não se anuncia pronta — assim o job jamais troca a
     * `cnd_federal` do provedor por um caminho que não tem como executar.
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

    /**
     * 🔴 O nó de RPA está VIVO? — e não apenas configurado.
     *
     * `configurado()` só olha se o token existe. Isso basta para os outros alvos, cujo nó é o
     * contêiner local: se ele cair, a chamada falha em segundos. Aqui o nó é REMOTO, alcançado por
     * túnel SSH, e o timeout da CND é de 540 s — se a instância cair, cada consulta ficaria 9
     * minutos pendurada antes de desistir. Com 3 workers, uma fila de CNDs travaria a plataforma
     * inteira por causa de uma máquina que nem é nossa.
     *
     * Cacheado por 60 s: a pergunta é feita a cada fonte de cada alvo de cada lote, e um `/saude`
     * por consulta seria mais tráfego que a própria emissão. Um minuto de atraso para perceber a
     * queda é irrelevante ao lado de 9 minutos pendurado.
     *
     * ⚠️ Nó fora do ar NÃO quebra o produto: a fonte deixa de se anunciar, o `CaminhoDiretoResolver`
     * não troca a instância, e a `CndFederalFonte` do provedor atende como sempre atendeu. O
     * cliente não percebe — perde-se a economia, não a certidão.
     */
    private function noRespondendo(): bool
    {
        return (bool) Cache::remember('cnd_federal_direta:no_vivo', 60, function () {
            $saude = $this->rpa()->saude();

            // `remember` NÃO guarda `null`/`false` de forma útil em todo driver — devolver int e
            // comparar aqui evita a sondagem virar 1 chamada por consulta no dia em que o nó cair.
            // Ver memory `feedback-cache-remember-nao-guarda-null`.
            return ($saude['ok'] ?? false) ? 1 : 0;
        });
    }

    /** Federal: serve qualquer UF. Só precisa do documento — e do nascimento, quando PF. */
    public function aplicavelPara(array $alvo): bool
    {
        $documento = $this->documento($alvo);

        if ($documento === '') {
            return false;
        }

        return strlen($documento) === 14 || $this->nascimento($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->documento($alvo) === '') {
            return 'A CND Federal precisa do CNPJ ou CPF do consultado.';
        }

        return 'A emissão direta na Receita para CPF exige a data de nascimento do titular.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            return $this->bloco([
                'status' => $this->veredito($raw),
                'certidao_codigo' => $this->texto($raw, 'certidao_codigo'),
                'emissao_data' => $this->texto($raw, 'emissao_data'),
                'data_validade' => $this->texto($raw, 'data_validade'),
                'mensagem' => $this->texto($raw, 'mensagem'),
                'nome' => $this->texto($raw, 'nome'),
                'situacao' => $this->texto($raw, 'situacao'),
                // `segunda-via` = a certidão já existia · `emissao` = criamos uma nova na Receita.
                // Fica na trilha porque só o segundo gera documento novo do lado deles.
                'via' => $this->texto($raw, 'via'),
                'tentativas_captcha' => isset($raw['tentativas']) ? (int) $raw['tentativas'] : null,
                // Lido e APAGADO pelo job depois de arquivar o PDF — nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['pdf'] ?? null,
                // URL do comprovante quando o desfecho veio do fallback pago (a InfoSimples entrega
                // `site_receipt`, não bytes). O job arquiva os dois caminhos.
                'comprovante' => $this->texto($raw, 'comprovante'),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // `SemDireitoCertidao` (= `611` da InfoSimples): a origem se recusou a emitir por dados
        // insuficientes. Resposta definitiva DELA sobre o alvo, e mesmo assim jamais irregular.
        if ($status === 'indeterminado') {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'mensagem' => $this->texto($raw, 'mensagem')
                    ?? 'A Receita Federal não conseguiu emitir a certidão pela Internet.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        // 🔴 `retry` PRODUZ BLOCO — e é o que faz a fonte aparecer na tela quando não entregou.
        //
        // Sem isto `normalizar()` devolvia `[]`, e a CND Federal simplesmente SUMIA do resultado:
        // o cliente pediu a certidão, esperou minutos e a tela não mencionava a fonte. Não dizia
        // "não conseguimos", não dizia nada. Medido no lote 564 (2026-09-04).
        //
        // ⚠️ O status continua `retry` de propósito, e a diferença é DINHEIRO: `ehFalhaEstornavel()`
        // lista `fatal` e `retry`, **não** `indeterminado`. Trocar por `indeterminado` para "ficar
        // bonito na tela" faria o cliente PAGAR por uma consulta que não entregou certidão. O bloco
        // resolve a visibilidade; o status resolve o estorno; são coisas separadas.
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
     * 🔴 Sem PDF NÃO é irregularidade — é ausência de resposta.
     *
     * A origem só devolve documento quando emite; o robô só emite quando passa no captcha. Um
     * `023` no fim do teto significa "não consegui entrar", e chamar isso de "Positiva" acusaria
     * de débito todo alvo consultado num dia ruim — exatamente o bug do `certidao_tcu` de
     * 2026-07-29, registrado no CLAUDE.md como regra dura.
     *
     * 🔴 **Com PDF, o tipo vai como a ORIGEM declarou.** A RFB usa três valores — `Negativa`,
     * `Positiva com efeitos de negativa` e `Positiva` — e é o mesmo vocabulário que as fontes do
     * provedor já devolvem (`CndEstadualFonte`, `CndtFonte`), lido por `CndFederal::analisar` e
     * pelo `CertidaoBadge`. A versão anterior fazia `=== 'Positiva' ? 'Positiva' : 'Negativa'` e
     * assim colapsava **"Positiva com efeitos de negativa" em "Negativa"**: débito com
     * exigibilidade suspensa aparecia no parecer como certidão limpa.
     */
    private function veredito(array $raw): string
    {
        // 🔴 A prova de que a certidão EXISTE tem três formas, e olhar só uma delas mente.
        //
        // O robô entrega `pdf` (bytes em base64); o fallback pago entrega `comprovante` (URL do
        // `site_receipt` da InfoSimples) e nunca `pdf`. A versão anterior testava só `pdf`, então
        // toda certidão vinda do fallback saía como INDETERMINADO — medido no lote 562
        // (2026-09-04): a CND do BANCO BRADESCO veio com número `A977.1A8D.2C38.8719` e validade
        // 03/11/2026, e o card dizia "indeterminada".
        //
        // O `certidao_codigo` entra como terceira forma porque é o que `CndFederal::analisar()` já
        // usa como sinal de "certidão de fato emitida": número em mãos significa documento emitido,
        // e o tipo dele é conclusivo.
        $temDocumento = filled($raw['pdf'] ?? null)
            || filled($raw['comprovante'] ?? null)
            || filled($raw['certidao_codigo'] ?? null);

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

    private function documento(array $alvo): string
    {
        return preg_replace(
            '/\D/',
            '',
            (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''),
        ) ?? '';
    }

    /** ISO `AAAA-MM-DD`, como a origem espera. */
    private function nascimento(array $alvo): ?string
    {
        $valor = trim((string) ($alvo['data_nascimento'] ?? $alvo['birthdate'] ?? ''));

        return $valor !== '' ? $valor : null;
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
