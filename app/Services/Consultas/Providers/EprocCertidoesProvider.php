<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\EprocCertidoes\CertidaoEprocDocumento;
use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\SessaoEprocGovbr;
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
 * §3.4. `protocoloPronto()` é a trava explícita que decide se esta porta se oferece. O contrato de
 * sucesso foi medido no envio real #7 (2026-09-29, pedido 2678909): `200` com "O seu pedido foi
 * cadastrado com sucesso" e o `Número do Pedido`. **Só essa forma vira `sucesso`**; qualquer outra
 * resposta a um POST que chegou é `fatal` para revisão humana — nunca reenvia às cegas um ato
 * jurídico que pode já ter acontecido.
 *
 * ⚠️ Status: `retry` é falha nossa ou da porta (sem resposta, PDF que não veio); `erro_participante`
 * é a origem dizendo algo sobre o PEDIDO (não encontrado, ainda em fila), que a fonte interpreta.
 *
 * Contrato e medições: `docs/verticais/advocacia/certidoes-govbr-eproc.md` §2.
 */
class EprocCertidoesProvider implements ConsultaProvider
{
    /** O TJMS aceita Chrome. O TJSP corta a conexão com esse agente também nas certidões. */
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

        return $this->obter($m[1], $base, $params);
    }

    /**
     * Etapa 1: protocola de verdade, pela sessão gov.br humana persistida (`RpaClient::protocolarEproc`).
     *
     * 🔴 **`protocoloPronto()` é quem decide SE este caminho roda** — chegar aqui já significa que a
     * fonte foi liberada. O RPA devolve o corpo cru (`amostraResposta`) e quem classifica é
     * {@see self::classificarProtocolo()}, com o contrato medido no envio real #7.
     */
    private function pedido(string $tribunal, array $params): RespostaProvider
    {
        // Segunda trava, do lado de quem executa: fonte vendida pela própria chave (TJMS falência e
        // inventários) não passa pelo `protocoloPronto()` do resolver.
        if ($tribunal === 'tjsc') {
            if (! TjscCivelEprocFonte::liberada() || ! SessaoEprocGovbr::viva('tjsc')) {
                return $this->resposta('fatal', 'O TJSC está indisponível para novos pedidos.');
            }
        } elseif (! config('consultas.providers.eproc_certidoes.protocolo_direto', false)) {
            return $this->resposta('fatal', 'O pedido direto ao portal eproc está desligado; nada foi solicitado.');
        }

        try {
            $r = app(RpaClient::class)->protocolarEproc($tribunal, $params);
        } catch (\Throwable $e) {
            if ($tribunal === 'tjsc') {
                return $this->resposta('fatal', 'Resposta perdida. Confira o protocolo no TJSC antes de repetir.');
            }

            return $this->resposta('retry', 'RPA indisponível ao protocolar no eproc: '.$e->getMessage());
        }

        if (($r['estado'] ?? null) !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            $recuperavel = $tribunal !== 'tjsc' && (bool) ($r['recuperavel'] ?? false);
            // A sessão caiu entre duas manutenções: marcar já, para o retry (que re-resolve o
            // caminho em `CaminhoDiretoResolver::efetiva()`) sair pela revenda.
            if ($codigo === 'SESSAO_EXPIRADA') {
                SessaoEprocGovbr::registrarCaida($tribunal);
            }
            Log::warning('eproc: protocolo direto falhou', ['tribunal' => $tribunal, 'codigo' => $codigo, 'recuperavel' => $recuperavel]);

            return $this->resposta(
                $recuperavel ? 'retry' : 'fatal',
                (string) ($r['mensagem'] ?? "Falha ao protocolar no eproc ({$codigo}).")
            );
        }

        // 🔴 NUNCA ler $r['http'] aqui — RpaClient::chamar() sobrescreve esse campo com o status
        // da chamada Laravel→RPA (sempre 200 se o container respondeu), apagando o status/location
        // REAIS do tribunal. O status verdadeiro vem em `respostaOrigem` (achado 2026-09-22, envio
        // real #5 — 5 protocolos reais analisados sem NUNCA ver o status verdadeiro do TJSP).
        return $this->classificarProtocolo(
            $tribunal,
            (array) ($r['respostaOrigem'] ?? []),
            (string) ($r['amostraResposta'] ?? ''),
            (string) ($params['email'] ?? ''),
            $tribunal === 'tjsc' ? (string) ($params['nome'] ?? '') : null,
        );
    }

    /**
     * Lê a resposta do `POST /processaCertidao`.
     *
     * - **Sucesso** (medido, envio #7): `200`, "O seu pedido foi cadastrado com sucesso" e
     *   `<strong>Número do Pedido</strong>: 2678909`. Frase E número, os dois — sem o número não há
     *   como baixar, e sucesso sem correlação vira cobrança sem entrega.
     * - **Validação** (envios #1–#3): o formulário volta com `alert-danger`. Nada foi criado; é
     *   `fatal` porque reenviar o mesmo corpo recusaria de novo, e a mensagem é a da origem.
     * - **Todo o resto** — o `500` dos envios #5/#6, `200` sem a frase, redirect: o pedido PODE ter
     *   nascido. `fatal` com a amostra no log, para um humano conferir antes de repetir.
     */
    private function classificarProtocolo(string $tribunal, array $origem, string $html, string $email, ?string $nomePedido = null): RespostaProvider
    {
        // Sem strip_tags: o TJSC abre com `<img src="...""`, e a aspa sobrando o fazia devolver vazio (01/01/2027).
        $visivel = (string) preg_replace(['/<!--.*?-->/s', '/<(script|style)\b[^>]*>.*?<\/\1>/is', '/<[^>]*>/'], ' ', $html);
        $texto = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($visivel, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $status = (int) ($origem['status'] ?? 0);

        if ($tribunal === 'tjsc' && (str_contains($html, 'alert-danger')
            || preg_match_all('/N[úu]mero do Pedido\s*:\s*\d+(?=\s|$)/u', $texto) !== 1)) {
            return $this->resposta('fatal', 'Resposta ambígua do TJSC. Confira o protocolo antes de repetir.');
        }

        if ($status === 200
            && str_contains($texto, 'pedido foi cadastrado com sucesso')
            && preg_match('/N[úu]mero do Pedido\s*:\s*(\d+)/u', $texto, $numero) === 1) {
            $tipo = preg_match('/Tipo de Certid[ãa]o\s*:\s*(.+?)\s+(?:CNPJ|CPF) Consultado/u', $texto, $t) === 1 ? $t[1] : null;
            Log::info('eproc: protocolo direto cadastrado', ['tribunal' => $tribunal, 'numero_pedido' => $numero[1]]);

            return $this->resposta('sucesso', null, array_filter([
                'numero_pedido' => $numero[1],
                'nome_pedido' => $nomePedido,
                'tipo_certidao' => $tipo,
                // O endereço do pedido vai para a correlação — ver `extrairCorrelacao()` da fonte.
                'email_envio' => $email !== '' ? $email : null,
            ]));
        }

        if ($tribunal === 'tjsc') {
            // A página de erro pode repetir todos os dados pessoais do formulário.
            return $this->resposta('fatal', 'O TJSC não confirmou o protocolo. Confira antes de repetir.');
        }

        if (preg_match_all('/<div[^>]*class="[^"]*alert-danger[^"]*"[^>]*>(.*?)<\/div>/isu', $html, $alertas) > 0) {
            $erros = collect($alertas[1])
                ->map(fn ($a) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</li>', '; ', $a)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), ' ;'))
                ->filter()->implode(' ');
            Log::warning('eproc: protocolo recusado na validação do formulário', ['tribunal' => $tribunal, 'erros' => $erros]);

            return $this->resposta('fatal', 'O eproc recusou o pedido: '.$erros);
        }

        Log::error('eproc: resposta do protocolo fora do contrato medido, pedido pode ter sido criado', [
            'tribunal' => $tribunal, 'respostaOrigem' => $origem, 'amostra' => mb_substr($html, 0, 40000),
        ]);

        return $this->resposta('fatal',
            'O eproc respondeu ao pedido de um jeito não reconhecido, confira manualmente antes de repetir.');
    }

    /**
     * Etapa 2: baixa a certidão do pedido. Idempotente — a origem entrega o mesmo PDF sempre, e
     * baixar não consome nada do tribunal nem cria ato.
     */
    private function obter(string $tribunal, string $base, array $params): RespostaProvider
    {
        $numero = trim((string) ($params['numero_pedido'] ?? ''));
        $documento = Documento::normalizar((string) ($params['cpf'] ?? $params['cnpj'] ?? $params['documento'] ?? ''));

        if ($numero === '' || $documento === '') {
            return $this->resposta('fatal', 'Conferência no eproc sem o número do pedido ou o documento do titular.');
        }

        $rotas = $tribunal === 'tjsc' ? config('consultas.providers.eproc_certidoes.download_tjsc') : [
            'formulario' => '/download', 'pdf' => '/certidao/download',
        ];
        if (empty($rotas['formulario']) || empty($rotas['pdf'])) {
            return $this->resposta('erro_participante', 'Aguardando a conferência do PDF do TJSC.');
        }
        $jar = new CookieJar;
        $formulario = $base.$rotas['formulario'];

        // A tela é visitada primeiro pelo cookie de sessão que ela emite — e porque é o caminho que
        // um humano percorre. Ela não é obrigatória para o download, mas custa uma requisição.
        $this->pegar($tribunal, $formulario, $jar);

        $resposta = $this->pegar($tribunal, $base.$rotas['pdf'].'?'.http_build_query([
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
                'O eproc não entregou a certidão deste pedido, ela pode ainda não ter sido emitida.');
        }

        $doc = CertidaoEprocDocumento::de($corpo);
        if ($tribunal === 'tjsc' && ! preg_match('/\b(?:TJSC|Santa Catarina)\b/iu', $doc->texto())) {
            return $this->resposta('erro_participante', 'Aguardando um PDF identificável do TJSC.');
        }

        return $this->resposta('sucesso', null, [
            'numero_pedido' => $numero,
            'certidao_codigo' => $doc->numeroCertidao(),
            'emissao_data' => $doc->emissao(),
            'nada_consta' => $doc->nadaConsta(),
            'registros' => $doc->registros(),
            'instancia' => $doc->instancia(),
            'segundo_grau' => $doc->ehSegundoGrau(),
            ...($tribunal === 'tjsc' ? ['nome_pedido' => $params['nome_pedido'] ?? ''] : []),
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

    private function pegar(string $tribunal, string $url, CookieJar $jar, ?string $referer = null): ?Response
    {
        try {
            $cliente = $this->cliente($tribunal, $jar);

            return ($referer === null ? $cliente : $cliente->withHeaders(['Referer' => $referer]))->get($url);
        } catch (\Throwable $e) {
            // A mensagem do cliente HTTP pode conter a URL com o pedido e o documento.
            Log::warning('eproc: falha ao buscar certidão', [
                'tribunal' => $tribunal,
                'caminho' => parse_url($url, PHP_URL_PATH),
                'falha' => $e::class,
            ]);

            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(string $tribunal, CookieJar $jar): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => $tribunal === 'tjsp' ? EsajProvider::AGENTE_EPROC : self::UA,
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
