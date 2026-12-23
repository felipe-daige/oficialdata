<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjdft\CertidaoTjdftDocumento;
use App\Support\Documento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões judiciais do TJDFT por API pública — `cnc-api.tjdft.jus.br`, o back do NUCER.
 *
 * Medido ao vivo em 2026-09-15, com seis certidões reais emitidas de graça: o canal do NUCER é uma
 * SPA Quasar sobre uma **API REST aberta**, e o contrato inteiro saiu do bundle antes de qualquer
 * chamada. São duas requisições para emitir e uma para baixar, todas gratuitas, **sem login** — o
 * Keycloak do tribunal existe, mas só as rotas `/interno/*` o exigem; `/api/ext/*` é a instância
 * pública do cliente HTTP deles.
 *
 * 🔴 **Desde dez/2026 o passo 1 exige ALTCHA** (medido em 22/12/2026: sem ele, `400 CaptchaInvalido`).
 * É prova de trabalho, não captcha de imagem: `GET /api/ext/captcha/desafio` devolve parâmetros PBKDF2
 * assinados, o cliente acha o contador e manda a solução no header `X-Altcha`, como a SPA faz no
 * navegador (`gr.adicionarCaptcha` no bundle). Resolvido aqui, sem solver pago: R$ 0, alguns segundos
 * de CPU (`resolverDesafioAltcha`). Vale para PJ e PF; o POST de emissão não pede.
 *
 * 🔴 **O CNPJ é a chave, e quem consulta a Receita é o TRIBUNAL.** `GET /api/ext/pessoas/{doc}`
 * devolve a razão social, e é ela que vai no pedido. É o OPOSTO do TJRS
 * ([[project-tjrs-certidoes-busca-por-nome]]), onde o nome era a chave da busca e um CNPJ
 * inexistente recebia certidão negativa. Aqui o inexistente é barrado no passo 1 (`500`
 * `ErroNaConsultaReceita`) e nunca chega à emissão — não há como fabricar um "nada consta".
 * Consequência de desenho: nunca mandar nome do NOSSO cadastro, só o que a origem resolveu.
 *
 * ⚠️ **CPF (só a cível): provado em 22/12/2026.** A SPA pede o nome junto do CPF e a origem confere
 * o PRIMEIRO nome na Receita no passo 1 (`GET /api/ext/pessoas/{doc}?nome=`, o mesmo parâmetro que
 * vai vazio no CNPJ): o nome informado vai em maiúsculas e sem acento (`nomeParaConferencia`). Na
 * prova o passo 1 devolveu o `nome_receita` inteiro, sem máscara, e ele é o que vai no pedido; o
 * nome conferido só entra se a origem um dia não o devolver. O erro de primeiro nome que não confere
 * não foi exercido (a SPA o chama de `PrimeiroNomeDiferenteNaReceitaError`): qualquer recusa nomeada
 * do passo 1 para CPF fecha sem cobrar. Ver `docs/provedores/tjdft/smokes.md`.
 *
 * 🔴 **A URL do PDF expira em 900 segundos** (`X-Amz-Expires=900`, MinIO presignado). O download
 * acontece na mesma execução, logo após o POST — não é um link para guardar e buscar depois, como
 * os 7 dias de [[project-comprovantes-expiram]].
 *
 * ⚠️ **Nem todo pedido sai na hora.** O `status` tem seis valores, e só `finalizada` entrega
 * documento. Alvo cujas partes precisam de triagem humana cai em `aberta` ("Em análise"), que o
 * próprio tribunal responde por e-mail em até 24 h — medido no acervo do BRB, cuja cível levou 29
 * DIAS entre pedido e emissão. Isso volta `fatal` (não cobra) e **não vira veredito**: "em análise"
 * é candidato a triar, não "consta processo" (§5 de
 * `docs/verticais/advocacia/certidoes-distribuicao-nacional.md`).
 */
class TjdftCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — mesma razão do `TjrsCertidoesProvider`: a origem espera um cliente comum. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    /** O único `status` que entrega documento. Os outros cinco não se vendem. */
    private const FINALIZADA = 'finalizada';

    /** O tribunal mandou o pedido para triagem de servidor do NUCER — resposta por e-mail. */
    private const EM_ANALISE = ['aberta', 'processando'];

    public function nome(): string
    {
        return 'tjdft_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug !== 'tjdft-certidoes/emitir') {
            return $this->resposta('fatal', "Slug desconhecido no TJDFT: {$slug}");
        }

        $api = rtrim((string) config('consultas.providers.tjdft_certidoes.url', 'https://cnc-api.tjdft.jus.br'), '/');
        $tipo = (string) ($params['tipo_certidao'] ?? '');
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if ($documento === '' || $tipo === '') {
            return $this->resposta('fatal', 'Pedido ao TJDFT sem documento ou sem tipo de certidão.');
        }

        $pf = Documento::ehCpf($documento);
        $nomeInformado = $pf ? self::nomeParaConferencia((string) ($params['nome'] ?? '')) : '';

        if ($pf && $nomeInformado === '') {
            return $this->resposta('fatal', 'Para CPF, o TJDFT confere o primeiro nome da pessoa na Receita antes de '
                .'emitir, e o pedido chegou sem o nome. Nada foi cobrado.');
        }

        // ── 0 · a verificação de segurança que o passo 1 exige (ALTCHA, prova de trabalho) ─────
        $altcha = $this->altcha($api);

        if ($altcha === null) {
            return $this->resposta('retry', 'O TJDFT não entregou a verificação de segurança, ou ela não foi resolvida a tempo.');
        }

        // ── 1 · quem é o alvo, segundo a Receita que o PRÓPRIO tribunal consulta ───────────────
        // CNPJ: `?nome=` vazio, como a SPA manda. CPF: o nome informado, que a origem confere.
        $pessoa = $this->pegar($api.'/api/ext/pessoas/'.rawurlencode($documento).'?nome='.rawurlencode($nomeInformado), ['X-Altcha' => $altcha]);

        if ($pessoa === null) {
            return $this->resposta('retry', 'O TJDFT não respondeu à identificação do consultado.');
        }

        if (! $pessoa->successful()) {
            return $this->identificacaoRecusada($pessoa, $pf);
        }

        $nome = trim((string) ($pessoa->json('nome_receita') ?? ''));

        // CPF: se o passo 1 não devolver o nome (ou devolver mascarado), vai o que ele acabou de conferir.
        if ($pf && ($nome === '' || str_contains($nome, '*'))) {
            $nome = $nomeInformado;
        }

        if ($nome === '') {
            return $this->resposta('retry', 'O TJDFT identificou o documento mas não devolveu a razão social.');
        }

        // ── 2 · o pedido ──────────────────────────────────────────────────────────────────────
        $envio = $this->postar($api.'/api/ext/solicitacoes', [
            // 🔴 O nome é o que a ORIGEM resolveu, nunca o do nosso cadastro (ver docblock).
            'nome' => $nome,
            'cpf_cnpj' => $documento,
            'nome_mae' => $params['nome_mae'] ?? null,
            'nome_pai' => $params['nome_pai'] ?? null,
            'tipo_certidao' => $tipo,
        ]);

        if ($envio === null) {
            return $this->resposta('retry', 'O TJDFT não respondeu ao pedido de certidão.');
        }

        if (! $envio->successful()) {
            return $this->pedidoRecusado($envio);
        }

        $certidao = (array) ($envio->json('certidao') ?? []);
        $situacao = strtolower((string) ($certidao['status'] ?? $certidao['situacao'] ?? ''));

        if (in_array($situacao, self::EM_ANALISE, true)) {
            return $this->emAnalise();
        }

        if ($situacao !== self::FINALIZADA) {
            return $this->resposta(
                'fatal',
                'O TJDFT não concluiu a emissão (situação "'.($situacao !== '' ? $situacao : 'desconhecida').'"). Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        $url = (string) ($certidao['url_certidao'] ?? '');

        if ($url === '') {
            return $this->resposta('retry', 'O TJDFT concluiu a emissão mas não devolveu o endereço do documento.');
        }

        // ── 3 · o documento, antes dos 900 segundos ───────────────────────────────────────────
        $pdf = $this->pegar($url);

        if ($pdf === null || ! $pdf->successful() || ! str_starts_with($pdf->body(), '%PDF')) {
            // A certidão EXISTE (o selo é o que a valida); só o download falhou. Reteste é seguro
            // e gratuito — e o link presignado é de curta validade, então tentar de novo é o certo.
            Log::warning('tjdft: certidão emitida e download sem PDF', [
                'tipo' => $tipo, 'solicitacao' => $certidao['id'] ?? null,
            ]);

            return $this->resposta('retry', 'O TJDFT emitiu a certidão mas não entregou o documento.');
        }

        $doc = CertidaoTjdftDocumento::de($pdf->body());

        return $this->resposta('sucesso', null, [
            'certidao_codigo' => $doc->codigo(),
            'certidao_codigo_conferencia' => $doc->codigoConferencia(),
            'solicitacao_id' => $certidao['id'] ?? null,
            'emissao_data' => $doc->emissao(),
            'validade_dias' => $doc->validadeDias(),
            'veredito' => $doc->veredito(),
            'nada_consta' => $doc->nadaConsta(),
            'natureza' => $doc->natureza(),
            'duas_instancias' => $doc->duasInstancias(),
            'quantidade_processos' => $doc->quantidadeProcessos(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'nome_origem' => $nome,
            // 🔴 `certidao_existente` = o TJDFT devolveu certidão VIGENTE já emitida, em vez de
            // emitir outra — e a base é compartilhada, então ela pode ter sido pedida por um
            // terceiro (medido: a cível do BRB veio emitida 4 dias antes, por outra pessoa).
            // O documento é autêntico e está na validade; quem lê o card precisa da DATA.
            'reaproveitada' => (bool) ($envio->json('certidao_existente') ?? false),
            // A origem serve o PDF por link efêmero: vão os bytes, e o motor os arquiva.
            'comprovante_bytes_base64' => base64_encode($pdf->body()),
        ], origemRespondeu: true);
    }

    /**
     * O passo 1 recusou o documento.
     *
     * `ErroNaConsultaReceita` é a origem FALANDO (ela consultou a Receita e não achou), então não
     * vota no breaker — é a cicatriz da CNDT de 2026-09-14, em que três documentos com dígito ruim
     * tiraram a fonte da venda para a base inteira ([[project-cndt-http-api-stateless]]).
     */
    private function identificacaoRecusada(Response $resposta, bool $pf = false): RespostaProvider
    {
        $erro = (string) ($resposta->json('erro') ?? '');

        // A verificação de segurança voltou recusada: é o nosso lado (solução velha ou errada), não o
        // documento nem o nome. Tentar de novo resolve um desafio novo.
        if ($erro === 'CaptchaInvalido') {
            Log::warning('tjdft: verificação de segurança recusada no passo 1', ['http' => $resposta->status()]);

            return $this->resposta('retry', 'O TJDFT recusou a verificação de segurança do passo 1.');
        }

        if ($erro === 'ErroNaConsultaReceita') {
            return $this->resposta(
                'fatal',
                'O TJDFT não conseguiu identificar este CPF/CNPJ na Receita Federal'
                    .($pf ? ' com o nome informado' : '').', e sem isso ele não emite certidão. 🔴 Isso '
                    .'NÃO significa que não existam processos: o documento sequer chegou a ser pesquisado. '
                    .'Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        // CPF com recusa NOMEADA pela origem e que não é queda (4xx, ou 500 com `erro`): o mais
        // provável é o primeiro nome não conferir. Repetir daria a mesma recusa. O código vai ao log
        // para a prova real fixar o nome do erro (ainda não medido).
        if ($pf && $erro !== '' && ($resposta->clientError() || $resposta->status() === 500)) {
            Log::warning('tjdft: CPF recusado na identificação', ['erro' => $erro, 'http' => $resposta->status()]);

            return $this->resposta(
                'fatal',
                'O TJDFT não confirmou o nome informado para este CPF na Receita Federal (ele confere o '
                    .'primeiro nome). Confira o nome e peça de novo. 🔴 Isso NÃO significa que não existam '
                    .'processos: o documento sequer chegou a ser pesquisado. Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        return $this->resposta('retry', 'O TJDFT recusou a identificação do consultado ('.$resposta->status().').');
    }

    /**
     * O nome que vai para a origem conferir: maiúsculas, sem acento e com um espaço entre as partes,
     * como a Receita grava. Isolado de propósito: é o ponto que a prova real pode ajustar.
     */
    public static function nomeParaConferencia(string $nome): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii($nome))));
    }

    /**
     * O valor do header `X-Altcha`: o desafio como a origem o mandou mais a solução, em JSON e base64,
     * exatamente o que a SPA envia. `null` se o desafio não veio ou não foi resolvido antes de expirar.
     */
    private function altcha(string $api): ?string
    {
        $resposta = $this->pegar($api.'/api/ext/captcha/desafio');
        $desafio = $resposta !== null && $resposta->successful() ? $resposta->json() : null;

        if (! is_array($desafio)) {
            return null;
        }

        // Até onde dá para procurar: o teto da config, e nunca além da validade do desafio (com folga).
        $limite = (float) config('consultas.providers.tjdft_certidoes.captcha_segundos', 200);
        $expira = (int) data_get($desafio, 'parameters.expiresAt', 0);
        if ($expira > 0) {
            $limite = min($limite, $expira - time() - 15);
        }

        $solucao = $limite > 0 ? self::resolverDesafioAltcha($desafio, $limite) : null;

        if ($solucao === null) {
            Log::warning('tjdft: verificação de segurança não resolvida', ['limite_s' => $limite]);

            return null;
        }

        return base64_encode((string) json_encode(['challenge' => $desafio, 'solution' => $solucao], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * ALTCHA v2 por PBKDF2, como o worker da SPA: senha = nonce + contador (uint32 big-endian), sal e
     * custo do desafio; a solução é o primeiro contador cuja chave derivada começa por `keyPrefix`.
     * `openssl_pbkdf2` é ~5x mais rápido que `hash_pbkdf2` (medido: 2,8 ms contra 14,7 ms por tentativa
     * com custo 5.000; o desafio de 22/12 saiu no contador 7.747, ~22 s).
     *
     * @param  array<string, mixed>  $desafio
     * @return array{counter: int, derivedKey: string}|null
     */
    public static function resolverDesafioAltcha(array $desafio, float $limiteSegundos): ?array
    {
        $p = (array) ($desafio['parameters'] ?? []);
        $algoritmo = match ((string) ($p['algorithm'] ?? '')) {
            'PBKDF2/SHA-256' => 'sha256',
            'PBKDF2/SHA-384' => 'sha384',
            'PBKDF2/SHA-512' => 'sha512',
            default => null,
        };
        $custo = (int) ($p['cost'] ?? 0);
        $tamanho = (int) ($p['keyLength'] ?? 32);
        $prefixo = strtolower((string) ($p['keyPrefix'] ?? ''));
        $hex = fn (mixed $v) => is_string($v) && $v !== '' && strlen($v) % 2 === 0 && ctype_xdigit($v) ? hex2bin($v) : false;
        $nonce = $hex($p['nonce'] ?? null);
        $sal = $hex($p['salt'] ?? null);

        if ($algoritmo === null || $custo < 1 || $tamanho < 1 || $nonce === false || $sal === false
            || $prefixo === '' || ! ctype_xdigit($prefixo) || strlen($prefixo) > $tamanho * 2) {
            return null;
        }

        $fim = microtime(true) + $limiteSegundos;

        for ($contador = 0; $contador <= 0xFFFFFFFF; $contador++) {
            if ($contador % 10 === 0 && microtime(true) > $fim) {
                return null;
            }
            $chave = openssl_pbkdf2($nonce.pack('N', $contador), $sal, $tamanho, $custo, $algoritmo);
            if ($chave === false) {
                return null;
            }
            $chaveHex = bin2hex($chave);
            if (str_starts_with($chaveHex, $prefixo)) {
                return ['counter' => $contador, 'derivedKey' => $chaveHex];
            }
        }

        return null;
    }

    /** O passo 2 recusou o pedido. */
    private function pedidoRecusado(Response $resposta): RespostaProvider
    {
        if ((string) ($resposta->json('erro') ?? '') === 'JaExisteSolicitacaoEmAnaliseError') {
            return $this->emAnalise();
        }

        return $this->resposta('retry', 'O TJDFT recusou o pedido de certidão ('.$resposta->status().').');
    }

    /**
     * 🔴 O desfecho mais delicado desta fonte.
     *
     * "Em análise" quer dizer que o tribunal encontrou partes a triar e mandou o caso para um
     * servidor do NUCER — o que pode ser o alvo, pode ser homônimo, e pode virar certidão negativa
     * no fim. Vender isso como "consta processo" acusaria alguém com base num passo de fila
     * (§5 da spec, e a mesma classe de erro de [[project-falso-nada-consta-lista]] na direção
     * contrária). Volta `fatal`: o valor é estornado e o texto diz o que aconteceu.
     */
    private function emAnalise(): RespostaProvider
    {
        return $this->resposta(
            'fatal',
            'O TJDFT não emitiu a certidão na hora: o pedido foi encaminhado para análise de servidor '
                .'do NUCER, que responde por e-mail em até 24 h. 🔴 Isso NÃO é um veredito, a análise '
                .'existe para separar o consultado de homônimos, e pode terminar em certidão negativa. '
                .'Nada foi cobrado.',
            origemRespondeu: true,
        );
    }

    /** @param  array<string, string>  $headers */
    private function pegar(string $url, array $headers = []): ?Response
    {
        try {
            return $this->cliente()->withHeaders($headers)->get($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    /** @param  array<string, mixed>  $corpo */
    private function postar(string $url, array $corpo): ?Response
    {
        try {
            return $this->cliente()->asJson()->post($url, $corpo);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'application/json, text/plain, */*',
            // A API declara `access-control-allow-origin` para o portal: é o cliente que ela espera.
            'Origin' => 'https://cnc.tjdft.jus.br',
            'Referer' => 'https://cnc.tjdft.jus.br/',
        ])->timeout((int) config('consultas.providers.tjdft_certidoes.timeout', 60));
    }

    /** Pausa entre requisições à origem pública gratuita — é o que mantém a porta aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.tjdft_certidoes.pausa_ms', 400)) * 1000);
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = [], ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }
}
