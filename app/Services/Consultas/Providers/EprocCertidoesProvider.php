<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\EprocCertidoes\CertidaoEprocDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões do **eproc** por HTTP, sem revenda — `certidoes.tjsp.jus.br`.
 *
 * 🔴 **Não confundir com o {@see SajCertidoesProvider}.** O TJSP roda dois sistemas que não se
 * enxergam: as 5 certidões de distribuição saem do SAJ (`esaj.tjsp.jus.br/sco`, nosso desde
 * 2026-09-11) e estas três saem do eproc, que é outro portal, outro acervo e outra autenticação. O
 * próprio documento manda somar um com o outro — *"Necessário complementar com a Certidão de
 * Distribuição de Ações Criminais SAJ SGC."* Nenhuma linha daquele provider serve aqui.
 *
 * ## Medido em 2026-09-18, do IP de produção, R$ 0,00 e sem nenhum ato
 *
 * **Etapa 2 (esta):** `GET /download` (formulário) → `GET /certidao/download?numero=&cpfcnpj=`.
 * Devolve `application/pdf` direto. Foi baixado assim o PDF dos TRÊS pedidos que a REVENDA havia
 * protocolado (2502822 · 2515707 · 2488753): o portal entrega ao portador do número, sem login.
 * Número inexistente devolve `302` de volta ao formulário — a origem não distingue "ainda não
 * emitida" de "não existe", e quem trata isso é a fonte.
 *
 * 🔴 **O campo do Turnstile precisa EXISTIR, não ser válido.** A página traz um widget da
 * Cloudflare, mas quem confere o token é um AJAX separado (`POST /verificar-recaptcha`) que só
 * governa o `submit` do formulário no navegador. O `GET /certidao/download` devolve `302` quando o
 * parâmetro falta e `200 application/pdf` quando ele está presente com qualquer conteúdo — medido
 * nos três pedidos. É o mesmo desenho já encontrado no TJBA (commit `75fc619`), e a decisão é a
 * mesma: não se compra token para atravessar um controle que a origem não aplica. **Quem conhece o
 * número do pedido e o documento do titular já é o dono da certidão** — é o que a tela pública
 * oferece a qualquer pessoa, e é só isso que se faz aqui.
 *
 * **Etapa 1 (protocolo):** exige conta GOV.BR nível prata ou ouro, mantida viva pelo mecanismo de
 * sessão persistida (`tjsp-eproc:sessao-manter`) — ver `docs/verticais/advocacia/certidoes-govbr-eproc.md`
 * §3.4. Construída em 2026-09-22 mas **sem nenhum envio real ainda**: `protocoloPronto()` é a
 * trava explícita (falsa por padrão) que decide se esta porta se oferece, e mesmo com ela ligada
 * o `pedido()` nunca devolve `sucesso` — o contrato de resposta do tribunal ainda não foi medido,
 * então até isso acontecer todo envio some como `fatal` para revisão humana, nunca reenvia às
 * cegas um ato jurídico que pode já ter acontecido.
 *
 * ⚠️ Status: `retry` é falha nossa ou da porta (sem resposta, PDF que não veio); `erro_participante`
 * é a origem dizendo algo sobre o PEDIDO (não encontrado, ainda em fila), que a fonte interpreta.
 *
 * Contrato e medições: `docs/verticais/advocacia/certidoes-govbr-eproc.md` §2.
 */
class EprocCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — mesma razão do `SajCertidoesProvider`: a origem espera cliente comum. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    public function nome(): string
    {
        return 'eproc_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! preg_match('#^eproc-certidoes/([a-z]+)/(pedido|obter)$#', $slug, $m)) {
            return $this->resposta('fatal', "Slug desconhecido no eproc de certidões: {$slug}");
        }

        $base = rtrim((string) config("consultas.providers.eproc_certidoes.portais.{$m[1]}", ''), '/');

        if ($base === '') {
            return $this->resposta('fatal', "Tribunal sem portal eproc de certidões configurado: {$m[1]}");
        }

        if ($m[2] === 'pedido') {
            return $this->pedido($m[1], $params);
        }

        return $this->obter($base, $params);
    }

    /**
     * Etapa 1: protocola de verdade, pela sessão gov.br humana persistida (`RpaClient::protocolarEproc`).
     *
     * 🔴 **`protocoloPronto()` é quem decide SE este caminho roda** (trava explícita, falsa por
     * padrão) — chegar aqui já significa que a fonte foi liberada. O que este método NÃO faz é
     * inventar um veredito de sucesso/erro: até o primeiro envio real autorizado, o contrato de
     * resposta do `POST /processaCertidao` não foi medido, então `estado=SUCESSO` do RPA (a
     * chamada funcionou, um POST chegou e voltou) também vira `fatal` — o pedido pode já ter sido
     * protocolado de verdade, e reenviar arriscaria duplicar um ato jurídico em nome do consultado.
     * Ver `docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4.
     */
    private function pedido(string $tribunal, array $params): RespostaProvider
    {
        try {
            $r = app(RpaClient::class)->protocolarEproc($tribunal, $params);
        } catch (\Throwable $e) {
            return $this->resposta('retry', 'RPA indisponível ao protocolar no eproc: '.$e->getMessage());
        }

        if (($r['estado'] ?? null) !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            $recuperavel = (bool) ($r['recuperavel'] ?? false);
            Log::warning('eproc: protocolo direto falhou', ['tribunal' => $tribunal, 'codigo' => $codigo, 'recuperavel' => $recuperavel]);

            return $this->resposta(
                $recuperavel ? 'retry' : 'fatal',
                (string) ($r['mensagem'] ?? "Falha ao protocolar no eproc ({$codigo}).")
            );
        }

        // 🔴 NUNCA logar $r['http'] aqui — RpaClient::chamar() sobrescreve esse campo com o status
        // da chamada Laravel→RPA (sempre 200 se o container respondeu), apagando o status/location
        // REAIS do tribunal. O status verdadeiro vem em `respostaOrigem` (achado 2026-09-22, envio
        // real #5 — 5 protocolos reais analisados sem NUNCA ver o status verdadeiro do TJSP).
        Log::info('eproc: protocolo direto enviado, aguardando classificação humana do contrato de resposta', [
            'tribunal' => $tribunal, 'respostaOrigem' => $r['respostaOrigem'] ?? null, 'amostra' => $r['amostraResposta'] ?? null,
        ]);

        return $this->resposta('fatal',
            'Protocolo enviado ao eproc — contrato de resposta ainda não medido; confira manualmente antes de repetir.');
    }

    /**
     * Etapa 2: baixa a certidão do pedido. Idempotente — a origem entrega o mesmo PDF sempre, e
     * baixar não consome nada do tribunal nem cria ato.
     */
    private function obter(string $base, array $params): RespostaProvider
    {
        $numero = trim((string) ($params['numero_pedido'] ?? ''));
        $documento = Documento::normalizar((string) ($params['cpf'] ?? $params['cnpj'] ?? $params['documento'] ?? ''));

        if ($numero === '' || $documento === '') {
            return $this->resposta('fatal', 'Conferência no eproc sem o número do pedido ou o documento do titular.');
        }

        $jar = new CookieJar;
        $formulario = $base.'/download';

        // A tela é visitada primeiro pelo cookie de sessão que ela emite — e porque é o caminho que
        // um humano percorre. Ela não é obrigatória para o download, mas custa uma requisição.
        $this->pegar($formulario, $jar);

        $resposta = $this->pegar($base.'/certidao/download?'.http_build_query([
            'numero' => $numero,
            // 🔴 A RAIZ também é aceita, e a tela diz isso ("Raiz ou completo, conforme o pedido da
            // certidão"). Vai o que o pedido usou, que é o que temos do alvo.
            'cpfcnpj' => $documento,
            'cf-turnstile-response' => $this->tokenTurnstile(),
            'enviar' => '',
        ]), $jar, $formulario);

        if ($resposta === null) {
            return $this->resposta('retry', 'O portal de certidões do eproc não respondeu ao download.');
        }

        $corpo = $resposta->body();

        if (! str_starts_with($corpo, '%PDF')) {
            // `302` de volta ao formulário é tudo que a origem diz quando o par número+documento
            // não abre um documento. Ela não separa "ainda não emitida" de "não existe".
            return $this->resposta('erro_participante',
                'O eproc não entregou a certidão deste pedido — ela pode ainda não ter sido emitida.');
        }

        $doc = CertidaoEprocDocumento::de($corpo);

        return $this->resposta('sucesso', null, [
            'numero_pedido' => $numero,
            'certidao_codigo' => $doc->numeroCertidao(),
            'emissao_data' => $doc->emissao(),
            'nada_consta' => $doc->nadaConsta(),
            'registros' => $doc->registros(),
            'instancia' => $doc->instancia(),
            'segundo_grau' => $doc->ehSegundoGrau(),
            'nome_certidao' => $doc->nome(),
            'solicitante' => $doc->solicitante(),
            // 🔴 O PDF traz a RAIZ do CNPJ, então quem decide se a certidão fala do alvo é o
            // documento — comparar strings acusaria divergência em toda certidão de PJ.
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'documento_confere' => $doc->confereCom($documento),
            // O eproc NÃO declara vigência; os 90 dias impressos são prazo de conferência.
            'validade_dias' => $doc->validadeDias(),
            'conferencia_dias' => $doc->conferenciaDias(),
            // A origem serve o PDF na sessão, não por URL estável: vão os bytes, e o motor arquiva.
            'comprovante_bytes_base64' => base64_encode($corpo),
        ]);
    }

    /**
     * O que vai no campo `cf-turnstile-response`.
     *
     * Configurável para que a resposta a uma mudança da origem seja uma env, não um deploy: se o
     * portal passar a validar o token de fato, o sintoma será `302` em todo download, e o remédio
     * (token real, de onde quer que venha) entra por aqui.
     */
    private function tokenTurnstile(): string
    {
        return (string) config('consultas.providers.eproc_certidoes.turnstile_token', 'nao-verificado');
    }

    private function pegar(string $url, CookieJar $jar, ?string $referer = null): ?Response
    {
        try {
            $cliente = $this->cliente($jar);

            return ($referer === null ? $cliente : $cliente->withHeaders(['Referer' => $referer]))->get($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
        ])
            ->timeout((int) config('consultas.providers.eproc_certidoes.timeout', 45))
            ->withOptions(['cookies' => $jar]);
    }

    /** Pausa entre requisições — educação com origem pública e gratuita, como no TJRJ e no SAJ. */
    private function respirar(): void
    {
        $ms = (int) config('consultas.providers.eproc_certidoes.pausa_ms', 400);

        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    private function resposta(string $status, ?string $mensagem, array $dados = []): RespostaProvider
    {
        return new RespostaProvider(
            status: $status,
            httpCode: $status === 'sucesso' ? 200 : 0,
            raw: $dados === [] ? ['errors' => array_filter([$mensagem])] : ['data' => [$dados]],
            mensagem: $mensagem,
            billable: false,
            price: 0.0,
            // 🔴 Robô nosso não compra chamada: `billable: false` não significa "a origem caiu".
            // Sem isto o breaker tiraria a fonte da venda porque um pedido ainda estava em fila —
            // foi o incidente da CNDT em 2026-09-14.
            origemRespondeu: in_array($status, ['sucesso', 'erro_participante'], true),
        );
    }
}
