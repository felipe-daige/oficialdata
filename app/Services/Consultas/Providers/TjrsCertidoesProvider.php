<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjrs\CertidaoTjrsDocumento;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões judiciais do TJRS por HTTP, sem revenda — `www.tjrs.jus.br/proc/alvara/`.
 *
 * Medido ao vivo em 2026-09-14: formulário único para 12 documentos, **sem captcha, sem login e
 * sem certificado**. São três chamadas, todas gratuitas: abrir o formulário (cookie de sessão),
 * `gera_alvara.php` (POST) e `alvara.php?identificador=…&t=…` (GET), que devolve o PDF.
 *
 * 🔴 **A pesquisa é pelo NOME.** O CNPJ vai impresso na certidão e NÃO é chave de busca: um CNPJ
 * inexistente (`99999999000191`) recebeu certidão negativa, e o CNPJ real da casa foi recusado —
 * o que decide é o nome. O próprio PDF declara: *"As informações fornecidas para a emissão desta
 * certidão são de livre preenchimento e de responsabilidade do emitente, não sendo submetidas a
 * processo de validação pelo sistema."* Por isso a fonte manda a razão social EXATA do cadastro,
 * com pontuação: sanear o nome trocaria a chave da pesquisa.
 *
 * 🔴 **Recusa não é veredito.** Quando o tribunal responde *"O documento solicitado não pode ser
 * fornecido por meio eletrônico"*, o texto é IDÊNTICO para quem tem processo (Banrisul) e para
 * quem só tem homônimo ou registro incompleto (o CNPJ da casa) — ele mesmo cita "possível
 * homonímia ou duplicidade de registros". Vira `fatal` (estorna, sem veredito), nunca "consta
 * processo": um falso positivo aqui acusaria alguém. Ver §5 de
 * `docs/verticais/advocacia/certidoes-distribuicao-nacional.md`.
 */
class TjrsCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — mesma razão do `EsajProvider`: a origem espera um cliente comum. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    /** A frase com que o TJRS recusa a emissão pela internet, palavra por palavra. */
    private const RECUSA = 'não pode ser fornecido por meio eletrônico';

    public function nome(): string
    {
        return 'tjrs_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug !== 'tjrs-certidoes/emitir') {
            return $this->resposta('fatal', "Slug desconhecido no TJRS: {$slug}");
        }

        $base = rtrim((string) config('consultas.providers.tjrs_certidoes.url', 'https://www.tjrs.jus.br'), '/');
        $formulario = $base.'/proc/alvara/';
        $jar = new CookieJar;

        $pagina = $this->pegar($formulario, $jar);

        if ($pagina === null || ! $pagina->successful() || ! str_contains($pagina->body(), 'gera_alvara.php')) {
            return $this->resposta('retry', 'O TJRS não entregou o formulário de certidões.');
        }

        $tipo = (string) ($params['tipo_documento'] ?? '');
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $pf = strtoupper((string) ($params['tipo_pessoa'] ?? 'PJ')) === 'PF';

        $envio = $this->postar($base.'/proc/alvara/gera_alvara.php', [
            'tipoDocumento' => $tipo,
            'tipoPessoa' => $pf ? 'F' : 'J',
            // 🔴 Sem saneamento: a busca é por este nome (ver docblock da classe).
            'nome' => (string) ($params['nome'] ?? ''),
            ($pf ? 'cpf' : 'cnpj') => $documento,
            'endereco' => (string) ($params['endereco'] ?? ''),
        ] + ($pf ? $this->camposPf($params) : []), $jar, $formulario);

        if ($envio === null || ! $envio->successful()) {
            return $this->resposta('retry', 'O TJRS não respondeu ao pedido de emissão.');
        }

        $corpo = $this->texto($envio->body());

        if (str_contains($corpo, self::RECUSA)) {
            // 🔴 Nos dois documentos de 2º GRAU (LC 135/2010) a recusa é RETENTÁVEL, e isso é
            // medição, não otimismo: em 2026-09-21 o mesmo alvo, com os mesmos params e no mesmo
            // minuto, emitiu em 2 de 3 tentativas. O desfecho ruim volta em ~10 s e o bom leva
            // 17-30 s — o tribunal DESISTE da busca e devolve a mesma página de sempre. Como a
            // origem é gratuita, retentar não custa nada além de latência, e o `retentarFontes`
            // do job faz isso sozinho (a fonte é idempotente, então `retestavel` é true).
            //
            // ⚠️ No 1º grau ela continua `fatal`, de propósito: lá a recusa é ESTÁVEL por nome —
            // o `F. D. D. SERVICOS LTDA` foi recusado nos 12 documentos ao longo de horas e de
            // dias. Retentar aquilo só gastaria tempo para chegar no mesmo lugar.
            return $this->resposta($this->ehSegundoGrau($tipo) ? 'retry' : 'fatal', $this->aviso($corpo), origemRespondeu: true);
        }

        $identificador = $this->identificador($envio->body());

        if ($identificador === null) {
            Log::warning('tjrs: emissão sem identificador e sem recusa conhecida', ['tipo' => $tipo]);

            return $this->resposta('retry', 'O TJRS devolveu uma página sem certidão e sem recado.');
        }

        $pdf = $this->pegar(
            $base.'/proc/alvara/alvara.php?identificador='.$identificador.'&t='.rawurlencode($tipo),
            $jar,
        );

        if ($pdf === null || ! $pdf->successful() || ! str_starts_with($pdf->body(), '%PDF')) {
            // A certidão EXISTE no tribunal (o identificador é o que a valida); só o download
            // falhou. Reteste é seguro e gratuito: a origem entrega o mesmo documento sempre.
            Log::warning('tjrs: certidão emitida e download sem PDF', [
                'tipo' => $tipo, 'identificador' => $identificador,
            ]);

            return $this->resposta('retry', 'O TJRS emitiu a certidão mas não entregou o documento.');
        }

        $doc = CertidaoTjrsDocumento::de($pdf->body());

        return $this->resposta('sucesso', null, origemRespondeu: true, dados: [
            'certidao_codigo' => $doc->codigo() ?? $identificador,
            'emissao_data' => $doc->emissao(),
            'validade_dias' => $doc->validadeDias(),
            'nada_consta' => $doc->nadaConsta(),
            'natureza' => $doc->natureza(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            // Âncora dos dois de 2º grau (LC 135/2010), que não imprimem CPF — ver `rg()`.
            'rg_certidao' => $doc->rg(),
            'rg_consultado' => preg_replace('/[^0-9A-Za-z]/', '', (string) ($params['rg'] ?? '')),
            // A origem serve o PDF na sessão: vão os bytes, e o motor os arquiva.
            'comprovante_bytes_base64' => base64_encode($pdf->body()),
        ]);
    }

    /**
     * Os campos que o formulário do TJRS mostra SÓ para pessoa física.
     *
     * A tela marca `class="campo"` (obrigatório no JS dela) em sexo, nome da mãe, nascimento,
     * nacionalidade, estado civil, RG e órgão expedidor; `nomePai` e `ufRg` não são obrigatórios.
     * ⚠️ Essa obrigatoriedade é do JAVASCRIPT — quem manda é o servidor, e o que ele exige de
     * verdade está medido em `docs/verticais/advocacia/certidoes-distribuicao-tjrs.md`.
     *
     * Armadilhas do formulário, medidas em 2026-09-21:
     *   - o `<select name="sexo">` carrega `id="nacionalidade"` (erro do HTML do tribunal); quem
     *     vale no POST é o NAME, então os dois campos viajam com os nomes certos;
     *   - `orgaoExpedidor` tem `maxlength=3` — "SSP", não "SSP/RS";
     *   - `nacionalidade` e `estadoCivil` são CÓDIGOS (1 = Brasileiro, 1 = Solteiro), não texto;
     *   - `dataNascimento` é `dd/mm/aaaa`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function camposPf(array $params): array
    {
        return array_filter([
            'sexo' => strtoupper((string) ($params['sexo'] ?? '')) === 'F' ? 'F' : 'M',
            'nomeMae' => (string) ($params['nome_mae'] ?? ''),
            'nomePai' => (string) ($params['nome_pai'] ?? ''),
            'dataNascimento' => (string) ($params['data_nascimento'] ?? ''),
            // 🔴 Sem default: `1`/`1` imprime "Brasileiro, Solteiro" sobre uma pessoa real. Era o
            // que o default da opção do smoke fazia, e o documento da segunda medição de PF saiu
            // afirmando um estado civil que ninguém informou. Vazio sai como lacuna, que é honesto.
            'nacionalidade' => (string) ($params['nacionalidade'] ?? ''),
            'estadoCivil' => (string) ($params['estado_civil'] ?? ''),
            'rg' => (string) ($params['rg'] ?? ''),
            // maxlength=3 na origem: manda o que couber, sem inventar.
            'orgaoExpedidor' => mb_substr((string) ($params['orgao_expedidor'] ?? ''), 0, 3),
            'ufRg' => (string) ($params['uf_rg'] ?? ''),
        ], fn (string $v): bool => $v !== '');
    }

    /** Os dois da LC 135/2010 — `tipoDocumento` 1 (criminal) e 10 (cível). */
    private function ehSegundoGrau(string $tipo): bool
    {
        return in_array($tipo, ['1', '10'], true);
    }

    /**
     * Só o AVISO do tribunal, sem a página em volta.
     *
     * 🔴 Achado do primeiro e2e real (2026-09-14): a tela de recusa é uma página inteira, e o
     * texto limpo dela começa no menu ("Processos > Alvará de Folha Corrida / Certidões Judiciais")
     * e termina em três e-mails de atendimento mais a hora da consulta — com o nome do consultado
     * colado no aviso ("...LTDAO documento solicitado..."), porque o HTML quebra ali. Isso ia
     * inteiro para o card do cliente. O que interessa é o parágrafo, do "O documento solicitado"
     * até o "dirija-se ao Foro mais próximo."
     */
    private function aviso(string $texto): string
    {
        $inicio = mb_strpos($texto, 'O documento solicitado');

        if ($inicio === false) {
            return mb_substr($texto, 0, 600);
        }

        $aviso = mb_substr($texto, $inicio);
        $fim = mb_strpos($aviso, 'Foro mais próximo.');

        return $fim === false
            ? mb_substr($aviso, 0, 600)
            : mb_substr($aviso, 0, $fim + mb_strlen('Foro mais próximo.'));
    }

    /** O `mostraAlvara('<32 hex>', '<tipo>')` que a tela de sucesso escreve no link do documento. */
    private function identificador(string $html): ?string
    {
        return preg_match("/mostraAlvara\('([0-9a-f]{32})'/", $html, $m) ? $m[1] : null;
    }

    private function pegar(string $url, CookieJar $jar): ?Response
    {
        try {
            return $this->cliente($jar)->get($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    /** @param  array<string, string>  $campos */
    private function postar(string $url, array $campos, CookieJar $jar, string $referer): ?Response
    {
        try {
            return $this->cliente($jar)->withHeaders(['Referer' => $referer])->asForm()->post($url, $campos);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(CookieJar $jar): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders(['User-Agent' => self::UA])
            ->timeout((int) config('consultas.providers.tjrs_certidoes.timeout', 60))
            ->withOptions(['cookies' => $jar]);
    }

    /** Texto limpo e em UTF-8 — a página do TJRS chega em ISO-8859-1. */
    private function texto(string $html): string
    {
        $utf8 = mb_check_encoding($html, 'UTF-8') ? $html : (string) mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        $semScript = (string) preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $utf8);
        $texto = html_entity_decode(strip_tags($semScript), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /** Pausa entre requisições à origem pública — é o que mantém a porta aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.tjrs_certidoes.pausa_ms', 500)) * 1000);
    }

    /**
     * @param  ?bool  $origemRespondeu  🔴 `true` quando o tribunal DEVOLVEU página — inclusive na
     *                                  recusa. Sem isto o breaker lê `billable: false` como "a
     *                                  origem caiu" e tira a fonte da venda para a base inteira por
     *                                  causa de alvos legítimos: foi o incidente da CNDT em
     *                                  2026-09-14, três documentos derrubando a fonte em 3 s.
     *                                  `null` (default) = falha de transporte, que o breaker deve
     *                                  mesmo contar.
     */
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
