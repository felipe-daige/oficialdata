<?php

namespace App\Services\Consultas\Cndt;

use App\Services\Rpa\EstadoLeitura;
use App\Support\ProxyResidencial;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A origem da CNDT: `cndt-certidao.tst.jus.br`, falada por HTTP direto.
 *
 * 🔴 **Não há navegador aqui, e isso é o desenho — não um atalho.** Até 2026-09-04 a CNDT saía pelo
 * contêiner de RPA porque a origem era JSF 1.2 + RichFaces, com `ViewState` opaco no servidor e
 * afinidade de balanceador por `JSESSIONID`+`INSTANCIA`: só um navegador fechava aquele fluxo. Em
 * 2026-09-05 o TST publicou a versão STATELESS (o `app.js` deles abre dizendo que substitui "os
 * postbacks Ajax4jsf + HttpSession do legado por fetch + blob puro"), e o portal virou duas
 * chamadas JSON. Dirigir um Chromium para disparar dois `fetch` seria peso morto: lane de
 * concorrência, RSS e rebuild de imagem para nada. Medido a R$ 0 da própria VPS, sem proxy.
 *
 * Contrato, medido em 2026-09-05:
 *
 * | Passo | Requisição | Resposta |
 * |---|---|---|
 * | 1 | `GET /api/captcha` | `200` `{token, imagem: <JPEG base64>, audio: <WAV base64\|null>}` |
 * | 2 | `POST /api/certidao` `{cpfCnpj, tokenDesafio, resposta, email}` | `200 application/pdf` (a certidão) |
 *
 * Erros do passo 2, com a grafia exata da origem:
 *
 * | HTTP | `erro` | Significado |
 * |---|---|---|
 * | `400` | `A resposta informada é incorreta` | OCR errou — desafio novo resolve |
 * | `400` | `Token com formato inválido` | token corrompido/expirado — desafio novo resolve |
 * | `422` | `O CNPJ / CPF informado é inválido.` | documento recusado, **validado ANTES do captcha** |
 *
 * ⚠️ O `422` sair antes do captcha é o que permite não queimar OCR com alvo ruim: a origem cobra a
 * validação do documento primeiro. Não inverter a ordem das checagens aqui achando que economiza.
 *
 * O contrato de saída imita o do contêiner (`{estado, codigo, mensagem, …}`) de propósito: o
 * `RpaCndtProvider` já sabia lê-lo, e trocar o transporte não podia obrigar a reescrever a
 * classificação de falha que já estava provada.
 */
class CndtOrigem
{
    private const BASE = 'https://cndt-certidao.tst.jus.br';

    /**
     * Códigos em que a origem NÃO respondeu — transporte caiu, ou o HTTP voltou de erro.
     *
     * 🔴 Existem separados porque o canário e o e-mail tratavam isto como quebra de FORMA, e as
     * duas coisas pedem ações opostas: forma alterada é conserto de código nosso; acesso caído é
     * conferir conectividade, IP de saída e esperar. Quem emite os dois é esta classe — por isso a
     * lista mora aqui, e {@see \App\Services\Rpa\CndtDisponibilidade} e
     * {@see \App\Notifications\RpaCanarioQuebrouAdmin} a leem daqui em vez de repetir strings.
     */
    public const CODIGOS_ACESSO = ['ORIGEM_INALCANCAVEL', 'ORIGEM_INDISPONIVEL'];

    /**
     * Códigos em que NÃO há forma a conferir, porque ninguém respondeu o conteúdo. É o que o
     * canário usa para devolver cedo sem marcar checagem quebrada.
     *
     * 🔴 Inclui a recusa do nosso egresso, mas {@see CODIGOS_ACESSO} NÃO — e a diferença é de
     * dinheiro. `CODIGOS_ACESSO` é spread dentro de `CndtDisponibilidade::CODIGOS_TRANSITORIOS`,
     * onde o desfecho conta streak e só abre o disjuntor na 3ª. A saída sem saldo é CONCLUSIVA na
     * primeira: não há nó para trocar nem azar de volta, todo nó devolve o mesmo `402`.
     */
    public const CODIGOS_SEM_RESPOSTA = [...self::CODIGOS_ACESSO, ProxyResidencial::RECUSA_SEM_SALDO];

    /**
     * Sessão pegajosa da saída residencial: nasce uma vez por instância, para o desafio e a emissão
     * saírem pelo MESMO nó. Token pego num IP e gasto em outro é recusa da origem que pareceria
     * OCR errado.
     */
    private readonly string $sessao;

    /**
     * Qual nó da sessão pegajosa está em uso. Avança quando o transporte falha, e é o que faz a
     * emissão sair pelo MESMO nó que serviu o desafio — não pelo primeiro que foi tentado.
     */
    private int $no = 0;

    public function __construct()
    {
        $this->sessao = Str::random(12);
    }

    /**
     * A origem é um portal público de tribunal e responde a `curl` sem exigir nada — mas serve o
     * `Referer`/`User-Agent` de um navegador porque é o que o fluxo real manda, e portal de tribunal
     * costuma ganhar filtro de borda sem aviso. Custa nada e evita um bloqueio silencioso.
     *
     * 🔴 **A saída pode ter de ser residencial, e isto NÃO é zelo — é a fonte de pé ou no chão.**
     * Medido no corte da VPS em 2026-09-06: do datacenter novo (São Paulo) o host dá 5/5 timeouts e
     * os demais endereços do TST devolvem `403`; do IP antigo respondia `200`. Pelo proxy
     * residencial, `200` em 2,3 s. Como o bloqueio é do IP de saída e pode mudar sem aviso nos dois
     * sentidos, o caminho é decidido por `RPA_CNDT_VIA_PROXY_RESIDENCIAL` — liga e desliga sem
     * deploy. Desligado, fala direto e não gasta banda paga.
     */
    private function http(int $timeout): PendingRequest
    {
        $http = Http::baseUrl(self::BASE)
            ->timeout($timeout)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36',
                'Referer' => self::BASE.'/gerarCertidao',
                'Accept' => 'application/json, application/pdf, */*',
            ]);

        if (! config('rpa.cndt.via_proxy_residencial')) {
            return $http;
        }

        $proxy = ProxyResidencial::url($this->sessao.$this->no);

        return $proxy !== null ? $http->withOptions(['proxy' => $proxy]) : $http;
    }

    /**
     * Passo 1: pega um desafio novo.
     *
     * 🔴 **Repete trocando de nó, e só em GET.** Saída residencial tem nó ruim: o próprio contrato
     * do PJe registra ~1 em 3 devolvendo `504` do proxy. Sem repetir, um nó ruim virava
     * `ORIGEM_INALCANCAVEL` — que o canário tratava como quebra de FORMA, abrindo o disjuntor na
     * primeira e tirando a fonte do catálogo. Foi o que aconteceu no dia da migração: o canário
     * acusou quebra três vezes enquanto 12 de 12 chamadas de shell passavam.
     *
     * Repetir aqui é seguro e grátis: `GET /api/captcha` é idempotente e a origem não cobra. A
     * EMISSÃO não ganha isto de propósito — repetir um POST que pode ter emitido é gastar OCR e,
     * pior, arriscar certidão duplicada.
     *
     * 🔴 **HTTP de erro é `ORIGEM_INDISPONIVEL`, não `FONTE_EM_MANUTENCAO`.** O segundo AFIRMA uma
     * coisa que o TST nunca declarou — página de manutenção quem tem é o ONR — e mandava o operador
     * procurar aviso que não existe. É a mesma leitura que o {@see self::daRecusa()} já fazia do
     * POST: as duas pernas passam a dizer o mesmo sobre a mesma origem.
     *
     * @return array{estado:string, codigo?:string, mensagem?:string, token?:string, imagemBase64?:string}
     */
    public function desafio(): array
    {
        try {
            $resposta = $this->get('/api/captcha', (int) config('rpa.cndt.timeout_desafio', 30));
        } catch (\Throwable $e) {
            return $this->falhaDeTransporte($e);
        }

        if (! $resposta->successful()) {
            return $this->falha('ORIGEM_INDISPONIVEL', "GET /api/captcha devolveu HTTP {$resposta->status()}", $resposta->status());
        }

        $json = $resposta->json();
        $token = is_array($json) ? (string) ($json['token'] ?? '') : '';
        $imagem = is_array($json) ? (string) ($json['imagem'] ?? '') : '';

        // 🔴 Forma inesperada é conserto de mão humana, não espera: a origem mudou o contrato de
        // novo. Devolver `FORMA_INESPERADA` faz o provider degradar a fonte na primeira, em vez de
        // queimar as N tentativas de OCR contra um endpoint que não serve mais captcha.
        if ($token === '' || $imagem === '') {
            return $this->falha('FORMA_INESPERADA', 'GET /api/captcha não devolveu {token, imagem}');
        }

        return ['estado' => EstadoLeitura::SUCESSO->value, 'token' => $token, 'imagemBase64' => $imagem];
    }

    /**
     * GET idempotente, com troca de nó nas falhas transitórias. O POST de emissão não passa aqui.
     *
     * Vale para TODO GET da classe, não só o desafio: o canário abre a landing e o formulário pelo
     * mesmo transporte, e enquanto ele não repetia, um nó ruim do proxy fazia o canário reprovar
     * um portal intacto.
     *
     * @throws ConnectionException quando o transporte falhou em todas as voltas
     */
    private function get(string $caminho, int $timeout): Response
    {
        $tentativas = max(1, (int) config('rpa.cndt.tentativas_transporte', 3));

        for ($i = 1; ; $i++) {
            try {
                $resposta = $this->http($timeout)->get($caminho);

                if ($i >= $tentativas || ! $this->trocaDeNoResolve($resposta)) {
                    return $resposta;
                }
            } catch (ConnectionException $e) {
                if ($i >= $tentativas) {
                    throw $e;
                }
            }

            // O nó fica: se a próxima volta der certo, a emissão sai por ele.
            $this->no++;
        }
    }

    /**
     * Resposta que OUTRO nó pode responder diferente — `504` do próprio proxy é o caso medido, e
     * `403` é como o TST recusa IP de datacenter.
     *
     * 🔴 Sem saída residencial não há nó para trocar: repetir seria bater três vezes num tribunal
     * para receber a mesma resposta. Falha de TRANSPORTE (timeout) repete de qualquer jeito — essa
     * pode ser azar da própria volta.
     */
    private function trocaDeNoResolve(Response $resposta): bool
    {
        return (bool) config('rpa.cndt.via_proxy_residencial')
            && ($resposta->serverError() || in_array($resposta->status(), [403, 408, 429], true));
    }

    /**
     * Passo 2: emite a certidão. Devolve os BYTES do PDF — quem arquiva é o provider, que é o
     * único ponto do fluxo que conhece o dono do arquivo.
     *
     * @return array{estado:string, codigo?:string, mensagem?:string, pdf?:string}
     */
    public function emitir(string $documento, string $token, string $resposta): array
    {
        try {
            $http = $this->http((int) config('rpa.cndt.timeout_emissao', 60))->post('/api/certidao', [
                'cpfCnpj' => $this->mascarar($documento),
                'tokenDesafio' => $token,
                // O campo da origem tem `text-transform: lowercase`: a tela nunca envia maiúscula,
                // e o OCR roda sem distinção de caixa.
                'resposta' => mb_strtolower($resposta),
                // A origem aceita `email` para ENVIAR a certidão em vez de devolvê-la. Sempre nulo:
                // quem entrega ao cliente somos nós, com o PDF arquivado na conta dele.
                'email' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->falhaDeTransporte($e);
        }

        $corpo = $http->body();

        if ($http->successful() && str_starts_with($corpo, '%PDF')) {
            return ['estado' => EstadoLeitura::SUCESSO->value, 'pdf' => $corpo];
        }

        return $this->daRecusa($http->status(), $corpo);
    }

    /**
     * Recusa da origem → código nosso.
     *
     * 🔴 `CAPTCHA_RECUSADO` é o caminho NORMAL, não uma anomalia: o OCR erra, e o provider pega um
     * desafio novo. Só o que não se resolve com outra volta vira código terminal.
     *
     * @return array{estado:string, codigo:string, mensagem:string}
     */
    private function daRecusa(int $status, string $corpo): array
    {
        $json = json_decode($corpo, true);
        $erro = is_array($json) ? trim((string) ($json['erro'] ?? '')) : '';

        // `200` que não é PDF: a origem respondeu OK e mandou outra coisa (JSON de envio por
        // e-mail, HTML de manutenção). Não sabemos ler — e não se inventa certidão.
        if ($status >= 200 && $status < 300) {
            return $this->falha('FORMA_INESPERADA', 'a origem respondeu '.$status.' sem PDF'.($erro !== '' ? ": {$erro}" : ''));
        }

        if ($status === 422) {
            return $this->falha('DOCUMENTO_RECUSADO', $erro !== '' ? $erro : 'a origem recusou o CPF/CNPJ informado');
        }

        if ($status === 400) {
            return $this->falha('CAPTCHA_RECUSADO', $erro !== '' ? $erro : 'a origem recusou a resposta do captcha');
        }

        // 429/5xx: a origem está de pé mas não atende agora. Transitório — o provider re-tenta.
        return $this->falha('ORIGEM_INDISPONIVEL', $erro !== '' ? $erro : "a origem devolveu HTTP {$status}", $status);
    }

    /**
     * Canário: valida a FORMA da origem, nunca o valor. R$ 0 por corrida — não emite, não gasta
     * OCR, não protocola nada.
     *
     * 🔴 **Esta é a peça que faltou.** Em 2026-09-04 o TST publicou a modernização do portal e a
     * CNDT parou de emitir; quem descobriu foi o lote #568 de um cliente, pagando. As checagens
     * abaixo são exatamente as que teriam acusado a troca no ciclo seguinte, de graça: se a landing
     * deixar de apontar para `/gerarCertidao`, se o formulário perder um campo, ou se `/api/captcha`
     * parar de servir `{token, imagem}`, o canário reprova e o disjuntor tira a fonte da venda
     * antes do cliente.
     *
     * @return array<string, mixed> no formato que o `rpa:canario` já sabe imprimir
     */
    public function canario(bool $conferirForma = true): array
    {
        $checagens = [];
        $quebradas = [];

        $reg = function (string $nome, bool $ok, string $esperado, string $obtido) use (&$checagens, &$quebradas) {
            $checagens[] = ['nome' => $nome, 'ok' => $ok, 'esperado' => $esperado, 'obtido' => $obtido];

            if (! $ok) {
                $quebradas[] = $nome;
            }
        };

        // 🔴 Falha de ACESSO sai por aqui, NUNCA como `FORMA_INESPERADA`: quem não respondeu não tem
        // forma a conferir. Em 2026-09-06 o canário de 10 em 10 min acusou "a origem mudou" a cada
        // nó ruim do proxy — o disjuntor abriu na primeira, a fonte saiu do catálogo e o e-mail
        // mandou caçar campo que ninguém tinha mexido, com o portal intacto o tempo todo.
        $acesso = function (array $falha) use (&$checagens, &$quebradas): array {
            return $falha + ['checagens' => $checagens, 'quebradas' => $quebradas];
        };

        try {
            // 🔴 A LANDING é a corrida barata e roda SEMPRE: 1,7 KB que provam a origem viva.
            //
            // Medido em 2026-09-19, contra a intuição: `/` = 1,7 KB, `/gerarCertidao` = 4,2 KB e
            // `/api/captcha` = **460 KB**, dos quais 452 KB são um `audio` (WAV de acessibilidade)
            // que nunca lemos. O desafio é 98,5% do custo de uma corrida — e não é ele que prova
            // vivacidade, é ele que prova CONTRATO. Inverter isso foi o conserto de 2026-09-19;
            // antes o caro rodava de 10 em 10 min e o barato 1×/h.
            $landing = $this->get('/', 20);

            if ($landing->status() !== 200) {
                return $acesso($this->falha('ORIGEM_INDISPONIVEL',
                    "GET / devolveu HTTP {$landing->status()}", $landing->status()));
            }

            $html = $landing->body();

            $reg('http.landing', true, '200', '200');
            $reg('landing.emitir', str_contains($html, 'href="/gerarCertidao"'), 'href="/gerarCertidao"',
                str_contains($html, 'href="/gerarCertidao"') ? 'presente' : 'AUSENTE');

            // Daqui para baixo é CONTRATO, e é o que custa banda: formulário e desafio.
            if ($conferirForma) {
                $form = $this->get('/gerarCertidao', 20);

                if ($form->status() !== 200) {
                    return $acesso($this->falha('ORIGEM_INDISPONIVEL',
                        "GET /gerarCertidao devolveu HTTP {$form->status()}", $form->status()));
                }

                $formHtml = $form->body();

                $reg('http.gerarCertidao', true, '200', '200');

                foreach (['id="cpfCnpj"', 'id="captcha-resposta"', 'id="captcha-token"', 'id="botao-emitir"'] as $campo) {
                    $reg('form.'.$campo, str_contains($formHtml, $campo), $campo,
                        str_contains($formHtml, $campo) ? 'presente' : 'AUSENTE');
                }

                // 🔴 O desafio é a peça CARA (460 KB, dos quais 452 KB de `audio` que descartamos)
                // e fica aqui dentro de propósito: ele prova o CONTRATO do captcha, não que a
                // origem está de pé — isso a landing já provou lá em cima por 1,7 KB.
                $desafio = $this->desafio();
                $ok = ($desafio['estado'] ?? '') === EstadoLeitura::SUCESSO->value;
                $codigo = (string) ($desafio['codigo'] ?? '');

                // O desafio não respondeu: devolve o código do ACESSO e não inventa checagem
                // quebrada — `api.captcha` não foi reprovada, foi deixada sem resposta.
                if (! $ok && in_array($codigo, self::CODIGOS_SEM_RESPOSTA, true)) {
                    return $acesso($desafio);
                }

                $reg('api.captcha', $ok, '{token, imagem}', $ok ? 'presente' : ($codigo !== '' ? $codigo : 'FALHOU'));

                if ($ok) {
                    // O JS da origem monta `data:image/jpeg;base64,…`; o header JPEG confirma que a
                    // imagem é imagem, e não uma página de erro embrulhada em base64.
                    $bytes = base64_decode((string) $desafio['imagemBase64'], true) ?: '';
                    $jpeg = str_starts_with($bytes, "\xFF\xD8\xFF");

                    $reg('captcha.jpeg', $jpeg, 'JPEG (FFD8FF)', $jpeg ? 'JPEG '.strlen($bytes).'B' : 'NÃO é JPEG');
                }
            }
        } catch (\Throwable $e) {
            // 🔴 Passa pelo `falhaDeTransporte()` por DOIS motivos, e o segundo custou 19 h: ele
            // classifica a recusa do nosso próprio proxy, e ele LOGA. Enquanto este ramo montava o
            // array à mão, a mensagem da exceção morria aqui — em 2026-09-18 a palavra "402" não
            // apareceu uma única vez no log, com o canário reprovando de 10 em 10 min.
            return $acesso($this->falhaDeTransporte($e));
        }

        return [
            'estado' => $quebradas === [] ? EstadoLeitura::SUCESSO->value : EstadoLeitura::FALHA->value,
            'codigo' => $quebradas === [] ? null : 'FORMA_INESPERADA',
            'mensagem' => $quebradas === [] ? 'forma da origem confere' : 'a origem mudou: '.implode(', ', $quebradas),
            'checagens' => $checagens,
            'quebradas' => $quebradas,
            'versaoSeletores' => 'http/2026-09-05',
        ];
    }

    /** CPF/CNPJ como a origem espera (o `formataCnpjCpf` do portal manda mascarado). */
    private function mascarar(string $bruto): string
    {
        $d = preg_replace('/\D/', '', $bruto);

        if (strlen($d) === 11) {
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d);
        }

        return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d);
    }

    /**
     * Transporte caiu — mas de qual lado? Se quem recusou foi a NOSSA saída paga, dizer
     * "origem inalcançável" manda o operador para o lugar errado: o TST pode estar intacto (e em
     * 2026-09-18 estava), e o que resolve é recarregar o tráfego, não esperar.
     *
     * @return array{estado:string, codigo:string, mensagem:string, http:int}
     */
    private function falhaDeTransporte(\Throwable $e): array
    {
        $recusa = ProxyResidencial::recusaPropria($e instanceof RequestException ? $e : null);

        if ($recusa !== null) {
            return $this->falha($recusa, 'a saída residencial recusou a chamada: '.$e->getMessage());
        }

        return $this->falha('ORIGEM_INALCANCAVEL', $e->getMessage());
    }

    /** @return array{estado:string, codigo:string, mensagem:string, http:int} */
    private function falha(string $codigo, string $mensagem, int $http = 0): array
    {
        Log::warning('cndt: origem não entregou', ['codigo' => $codigo, 'mensagem' => $mensagem]);

        return ['estado' => EstadoLeitura::FALHA->value, 'codigo' => $codigo, 'mensagem' => $mensagem, 'http' => $http];
    }
}
