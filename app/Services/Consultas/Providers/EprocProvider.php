<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\FichaParser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * eproc lido direto da consulta pública, por HTTP — R$ 0,00 de origem, um captcha por consulta.
 *
 * ## Por que existe, e por que não é mais uma porta do `EsajProvider`
 *
 * O `EsajProvider` já fala com UM eproc: a `consulta_unificada` do TJSP, que é uma instalação
 * atípica (Turnstile, `instancias` com códigos próprios, 10 eventos e ponto final). O eproc
 * PADRÃO — o que roda em TRF6, TJAC, TJRJ, TJMG, TJSC, STM e nos militares — é outro contrato:
 * captcha de imagem embutido, `externo_controlador.php`, e a trilha INTEIRA disponível.
 * Pendurar o segundo no primeiro faria o TJSP decidir o desenho de mais oito tribunais.
 *
 * ## Medido em 2026-09-02 no TRF6 (`eproc1g.trf6.jus.br`), via proxy BR
 *
 * | eixo | resultado |
 * |---|---|
 * | por número | ficha + **79 eventos, do 1 ao 79, sem buraco** |
 * | por CNPJ | relação com **61 processos**, cada linha com o `hash` da ficha |
 * | documento | `acessar_documento_publico` responde `200` **sem login** |
 *
 * 🔴 **Por que isto importa mais que o número:** a fonte PJe do TRF6, que está no ar, devolve
 * `nao_encontrado` para processo NATIVO do TRF6 — 0 de 3 no censo, contra 2 de 2 nos herdados do
 * TRF1. E o DJEN mostra **232 de 250** publicações do TRF6 saindo pelo eproc. A fonte que
 * temos hoje responde "não consta" para a maioria do acervo.
 *
 * ## O captcha
 *
 * Vem como `data:image/png;base64` DENTRO do `divInfraCaptcha` — não há endpoint de imagem para
 * chamar. Some com a sessão, então extrair, resolver e postar têm de compartilhar o pote de
 * cookies.
 *
 * 🔴 **2Captcha, não CapSolver.** Medido no mesmo insumo: para `Tnaa` o CapSolver devolveu `naa`
 * (comeu um caractere) e para `4aKJ` devolveu `4akj`; o 2Captcha devolveu `tnaa` em 5,3 s. É a
 * mesma reprovação que `docs/plataforma/rpa/cndt-tst.md` já registrou para o captcha do PJe/TST.
 *
 * ✅ **E o que salva a caixa: o eproc NÃO valida maiúscula.** `tnaa` foi aceito para `Tnaa` — o
 * POST devolveu a ficha. Nenhum dos dois solvers acerta caixa nesta fonte; se um dia um eproc
 * validar, esta fonte para de funcionar e {@see self::erroDeValidacao()} é quem vai dizer isso em
 * voz alta, em vez de virar "nada consta".
 *
 * ## A armadilha do erro invisível
 *
 * Captcha errado devolve **`200` com o formulário de volta**, e a razão fica escondida em
 * `<textarea id="txaInfraValidacao" style="display:none">Código da imagem (captcha) incorreto.</textarea>`.
 * Quem não ler esse textarea lê a resposta como "processo não existe" — o desfecho que um produto
 * de prazo não pode produzir.
 *
 * ## O charset
 *
 * A origem entrega **latin-1 de verdade** (`charset=iso-8859-1`, e `mb_check_encoding(…, 'UTF-8')`
 * é `false`). Ler como UTF-8 não estoura: o `preg_replace('/\s+/u')` do parser devolve `null` e o
 * campo vira string vazia — some TODO evento com acento, em silêncio. Medido: 12 eventos de 79
 * sobrevivem sem a conversão. Por isso {@see self::corpo()} converte antes de qualquer parse.
 */
class EprocProvider implements ConsultaProvider
{
    public function __construct(
        private readonly FichaParser $parser = new FichaParser,
        private ?TwoCaptcha $solver = null,
    ) {}

    /**
     * O solver, resolvido tarde para o teste poder injetar o dele.
     *
     * 🔴 **2Captcha, e não CapSolver, é medição — não preferência.** No mesmo captcha o CapSolver
     * devolveu `naa` para `Tnaa` e `4akj` para `4aKJ`; o 2Captcha devolveu `tnaa`. Trocar aqui
     * sem remedir devolve esta fonte ao estado de "responde formulário e ninguém entende por quê".
     */
    private function solver(): TwoCaptcha
    {
        return $this->solver ??= app(TwoCaptcha::class);
    }

    public function nome(): string
    {
        return 'eproc';
    }

    /**
     * @param  string  $slug  `eproc/{tribunal}/{caderno}` — ex.: `eproc/trf6/primeiro-grau`
     * @param  array{processo?: ?string, documento?: ?string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $portal = $this->portalDe($slug);

        if ($portal === null) {
            return $this->falha('Tribunal sem portal eproc configurado.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;

        if ($numero === null && $documento === null) {
            return $this->falha('A consulta ao eproc precisa do número do processo ou do CPF/CNPJ da parte.');
        }

        // Um pote por consulta: o captcha é preso à sessão, e a ficha e o documento que vêm depois
        // só abrem dentro dela. Ver o cabeçalho da classe.
        $jar = new CookieJar;

        $formulario = $this->pegar($portal, 'externo_controlador.php?acao=processo_consulta_publica', $jar);

        if ($formulario === null) {
            return $this->falha('O eproc não respondeu ao formulário de consulta.');
        }

        $captcha = $this->resolverCaptcha($this->corpo($formulario));

        if ($captcha === null) {
            // Sem token não se chuta: postar em branco devolve o mesmo `200` de captcha errado, e
            // aí gastaríamos uma chamada para produzir uma resposta indistinguível de ausência.
            return $this->falha('Não foi possível resolver o código de confirmação do eproc.');
        }

        $resposta = $this->buscar($portal, $jar, $captcha, $numero, $documento);

        if ($resposta === null) {
            return $this->falha('O eproc não respondeu à consulta.');
        }

        $html = $this->corpo($resposta);

        if (($erro = $this->erroDeValidacao($html)) !== null) {
            // `retry`, NUNCA `nao_encontrado`: o processo pode existir e nós é que não passamos na
            // porta. Chamar isto de "nada consta" apagaria acervo do cliente.
            return $this->retry($erro);
        }

        return $numero !== null
            ? $this->umProcesso($portal, $jar, $html)
            : $this->relacao($html);
    }

    // ------------------------------------------------------------------ desfechos

    /** A ficha de UM processo, com a trilha COMPLETA quando o portal a oferece. */
    private function umProcesso(array $portal, CookieJar $jar, string $html): RespostaProvider
    {
        $html = $this->comTodosOsEventos($portal, $jar, $html);

        $ficha = $this->parser->ficha($html);

        if ($ficha === []) {
            return $this->retry('O eproc não respondeu num formato reconhecido.');
        }

        // 🔴 O `FichaParser` rotula toda captura como `ultimos_10_eventos_publicos` — verdade na
        // porta do TJSP, que ele foi escrito para ler, e MENTIRA aqui quando o segundo salto
        // trouxe a lista inteira. Manter o rótulo faria `LinhaDoTempoProcesso` desenhar marco de
        // horizonte em trilha completa, e a API declarar decepado o que está inteiro.
        //
        // A convenção do produto é a AUSÊNCIA do campo (ver `Processo::extras` e o `unset` gêmeo
        // em `EsajProvider`), não um valor novo — quem consome já lê "sem declaração = completa".
        //
        // O teste é `menor === 1`: o eproc numera de 1 em diante sem buraco, então uma lista que
        // começa no evento 1 é o processo inteiro. Sem isso não se apaga o rótulo, e a janela
        // continua declarada — errar para o lado de declarar janela a mais é seguro; a menos, não.
        if ((int) ($ficha['eventos_janela']['menor'] ?? 0) === 1) {
            unset($ficha['janela_movimentacoes']);
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$ficha],
        ]);
    }

    /**
     * A relação por documento da parte.
     *
     * Devolve o que a LISTA traz (número e partes), sem abrir ficha por ficha: cada ficha custaria
     * um captcha novo, e uma parte com 61 processos viraria R$ 0,90 numa consulta só. Quem quiser
     * a trilha de um deles endereça pelo número, que é o caminho do monitoramento.
     */
    private function relacao(string $html): RespostaProvider
    {
        $itens = $this->itensDaRelacao($html);

        if ($itens === []) {
            return $this->vazio('Nenhum processo deste documento consta neste tribunal.');
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => count($itens),
            'processos' => $itens,
        ]);
    }

    // ------------------------------------------------------------------ trilha completa

    /**
     * 🔴 **O muro de 10 eventos do TJSP NÃO é regra da família.**
     *
     * A ficha abre mostrando os 10 últimos eventos, e o `esaj-direto.md` registra, para a
     * `consulta_unificada` do TJSP, que "o muro é REAL e não há brecha". Isso vale LÁ. Aqui a
     * própria ficha traz um link `&eventos=true` com o `hash` do processo, e ele responde a lista
     * inteira sem login: medido no `6024237-62.2025.4.06.3800`, **79 eventos contra os 10** da
     * primeira tela — e contra os 15 que a fonte PJe do mesmo tribunal entrega.
     *
     * Presumir o muro teria entregue um terço do produto. É o mesmo erro que manteve cinco
     * acervos de 2º grau do e-SAJ fora por meses: medição de um tribunal virando lei da família.
     *
     * Falhou o segundo salto? Devolve o HTML da primeira tela. Dez eventos verdadeiros valem mais
     * que uma exceção.
     */
    private function comTodosOsEventos(array $portal, CookieJar $jar, string $html): string
    {
        if (! preg_match('/href="(externo_controlador\.php\?acao=processo_seleciona_publica[^"]*eventos=true[^"]*)"/i', $html, $m)) {
            return $html;
        }

        $completo = $this->pegar($portal, html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $jar);

        if ($completo === null) {
            return $html;
        }

        $corpo = $this->corpo($completo);

        // Só troca se a lista completa REALMENTE trouxe mais atos. Página de erro que responde
        // `200` substituiria uma ficha boa por nada — e o desfecho pareceria sucesso.
        return substr_count($corpo, 'infraTr') > substr_count($html, 'infraTr') ? $corpo : $html;
    }

    // ------------------------------------------------------------------ captcha

    /**
     * Extrai a imagem embutida e devolve o texto, ou `null`.
     *
     * O `data:` fica dentro do `divInfraCaptcha`; buscar o primeiro `data:image` da página inteira
     * traria o ícone do áudio, que é outra imagem e não tem letra nenhuma.
     */
    private function resolverCaptcha(string $html): ?string
    {
        $inicio = strpos($html, 'divInfraCaptcha');

        if ($inicio === false) {
            return null;
        }

        if (! preg_match('/data:image\/png;base64,([A-Za-z0-9+\/=]+)/', substr($html, $inicio), $m)) {
            return null;
        }

        return $this->solver()->resolverImagem($m[1], ['case' => true]);
    }

    /**
     * A razão da recusa, que a origem esconde num `<textarea>` invisível.
     *
     * Devolve `null` quando não há recusa. O texto vem da PRÓPRIA origem — repassá-lo é o que
     * permite distinguir "captcha errado" (nosso problema, `retry`) de qualquer outra validação.
     */
    private function erroDeValidacao(string $html): ?string
    {
        if (! preg_match('/id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/si', $html, $m)) {
            return null;
        }

        $texto = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $texto !== '' ? $texto : null;
    }

    // ------------------------------------------------------------------ HTTP

    private function buscar(array $portal, CookieJar $jar, string $captcha, ?string $numero, ?string $documento): ?Response
    {
        $campos = [
            'hdnInfraTipoPagina' => 1,
            'txtNumProcesso' => $numero ?? '',
            'txtNumChave' => '',
            'txtNumChaveDocumento' => '',
            'txtStrParte' => '',
            'chkFonetica' => 'N',
            'txtCpfCnpj' => $documento ?? '',
            'txtStrOAB' => '',
            'txtInfraCaptcha' => $captcha,
            'hdnInfraCaptcha' => 0,
            'hdnInfraSelecoes' => 'Infra',
            'sbmNovo' => 'Consultar',
        ];

        if ($documento !== null) {
            // 11 dígitos é CPF, 14 é CNPJ. O rádio é obrigatório: sem ele a origem devolve a
            // relação do tipo errado, ou nada.
            $campos['rdoTipo'] = strlen($documento) === 11 ? 'CPF' : 'CNPJ';
        }

        $url = $this->url($portal, 'externo_controlador.php?acao=processo_consulta_publica'
            .'&acao_origem=principal&acao_retorno=processo_consulta_publica');

        try {
            return $this->cliente($portal, $jar)
                ->asForm()
                ->withHeaders(['Referer' => $this->url($portal, 'externo_controlador.php?acao=processo_consulta_publica')])
                ->post($url, $campos);
        } catch (\Throwable) {
            return null;
        }
    }

    private function pegar(array $portal, string $caminho, CookieJar $jar): ?Response
    {
        try {
            $resposta = $this->cliente($portal, $jar)->get($this->url($portal, $caminho));
        } catch (\Throwable) {
            return null;
        }

        return $resposta->successful() ? $resposta : null;
    }

    private function cliente(array $portal, CookieJar $jar)
    {
        $http = Http::withOptions(['cookies' => $jar, 'allow_redirects' => true])
            ->timeout((int) config('consultas.providers.eproc.timeout', 40))
            // User-Agent de navegador: a origem fica atrás de balanceador, e requisição sem
            // identificação é a primeira coisa que uma regra de borda recusa.
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.eproc.user_agent')]);

        return ($proxy = $this->proxyBr($portal)) !== null ? $http->withOptions(['proxy' => $proxy]) : $http;
    }

    /** Saída pelo Brasil, reusando a mesma VM do RPA. Ver `EsajProvider::proxyBr()`. */
    private function proxyBr(array $portal): ?string
    {
        if (! $portal['via_proxy'] || ! config('rpa.proxy.ativo')) {
            return null;
        }

        $host = (string) config('rpa.proxy.host');
        $porta = (int) config('rpa.proxy.porta');

        if ($host === '' || $porta === 0) {
            return null;
        }

        $usuario = rawurlencode((string) config('rpa.proxy.usuario'));
        $senha = rawurlencode((string) config('rpa.proxy.senha'));
        $credencial = $usuario !== '' ? "{$usuario}:{$senha}@" : '';

        return sprintf('%s://%s%s:%d', config('rpa.proxy.tipo', 'http'), $credencial, $host, $porta);
    }

    private function url(array $portal, string $caminho): string
    {
        return $portal['base'].'/'.$portal['app'].'/'.ltrim($caminho, '/');
    }

    /**
     * O corpo em UTF-8, convertido a partir do charset DECLARADO.
     *
     * ⚠️ Não é zelo: ler o latin-1 do eproc como UTF-8 faz o `preg_replace('/\s+/u')` do parser
     * devolver `null`, e todo evento acentuado vira string vazia. Medido no TRF6: **12 eventos de
     * 79** sobrevivem sem esta conversão, sem erro nenhum no caminho.
     */
    private function corpo(Response $resposta): string
    {
        $corpo = $resposta->body();
        $declarado = '';

        if (preg_match('/charset=["\']?([\w-]+)/i', (string) $resposta->header('Content-Type'), $m)) {
            $declarado = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($corpo, 0, 4096), $m)) {
            $declarado = $m[1];
        }

        if (strcasecmp($declarado, 'UTF-8') === 0 && mb_check_encoding($corpo, 'UTF-8')) {
            return $corpo;
        }

        return mb_convert_encoding($corpo, 'UTF-8', $declarado ?: 'ISO-8859-1');
    }

    // ------------------------------------------------------------------ relação

    /**
     * Linhas da relação por documento: número, partes e o `hash` que endereça a ficha.
     *
     * @return list<array<string, string>>
     */
    private function itensDaRelacao(string $html): array
    {
        preg_match_all(
            '/<a href="(externo_controlador\.php\?acao=processo_seleciona_publica[^"]+)"[^>]*>\s*([\d.\-]{20,25})\s*<\/a>/i',
            $html,
            $achados,
            PREG_SET_ORDER,
        );

        $itens = [];

        foreach ($achados as $a) {
            $itens[] = [
                'processo' => trim($a[2]),
                'ficha_url' => html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }

        return $itens;
    }

    // ------------------------------------------------------------------ config

    /** @return array{base: string, app: string, via_proxy: bool, grau_slug: string}|null */
    private function portalDe(string $slug): ?array
    {
        $partes = explode('/', trim($slug, '/'));

        if (count($partes) < 3 || $partes[0] !== 'eproc') {
            return null;
        }

        $portal = config("consultas.providers.eproc.portais.{$partes[1]}.{$partes[2]}");

        if (! is_array($portal) || ($base = (string) ($portal['url'] ?? '')) === '') {
            return null;
        }

        // ⚠️ O prefixo do app MUDA por instalação — `/eproc`, `/eproc1g`, `/eprocV2`,
        // `/eproc_1g_prod`, `/consulta1g`. Testar só `/eproc` devolve `404` em cinco tribunais que
        // estão de pé. O permalink que o DJEN publica é quem entrega o prefixo certo.
        $app = trim((string) ($portal['app'] ?? 'eproc'), '/');

        return [
            'base' => rtrim($base, '/'),
            'app' => preg_match('/^[a-z0-9_]+$/i', $app) === 1 ? $app : 'eproc',
            'via_proxy' => (bool) ($portal['via_proxy'] ?? false),
            'grau_slug' => $partes[2],
        ];
    }

    // ------------------------------------------------------------------ respostas

    private function sucesso(array $data): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: $this->custoCaptcha());
    }

    private function vazio(string $mensagem): RespostaProvider
    {
        return new RespostaProvider(
            'nao_encontrado',
            200,
            ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
            $mensagem,
            billable: false,
            price: $this->custoCaptcha(),
        );
    }

    private function retry(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $this->custoCaptcha());
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }

    /**
     * O que a consulta custou do NOSSO caixa: um token de 2Captcha.
     *
     * Declarado mesmo quando a consulta não acha nada — o token foi comprado do mesmo jeito, e
     * esconder isso faria a fonte parecer mais barata do que é.
     */
    private function custoCaptcha(): float
    {
        return (float) config('consultas.providers.eproc.custo_captcha', 0.015);
    }
}
