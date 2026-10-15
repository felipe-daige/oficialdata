<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjmt\CertidaoTjmtDocumento;
use App\Services\Consultas\Tjmt\SecModalidade;
use App\Support\DataBr;
use App\Support\Egresso\Egresso;
use App\Support\PdfTexto;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Certidões online do TJMT pelo SEC — seis modalidades PF, grátis, emissão na hora. Medido em
 * 2026-10-15 com emissões reais: docs/provedores/tjmt/certidoes-sec.md.
 *
 * - HTTP direto: o TJMT reseta ClientHello com ML-KEM, então navegador não serve (o PHP passa).
 * - reCAPTCHA v3 resolvido pelo CapSolver, token no CABEÇALHO `gToken`; o captcha de imagem não
 *   precisou de resposta válida (medido).
 * - 1º grau e eleitoral 1º grau falam com `sec-api`; 2º grau e eleitoral 2º grau, com `sec2gestao`.
 * - 🔴 O 2º grau emitiu com nome EM BRANCO quando a consulta da pessoa falhou: sem nome não emite, e o
 *   PDF é conferido (grau, tipo, CPF, nome, veredito) antes de virar `sucesso`.
 * - Recusa sem veredito (`errorNumber: 99`) = `fatal` estornado; `processos: true` do 2º grau é
 *   veredito → `sucesso` sem documento.
 */
class TjmtSecProvider implements ConsultaProvider
{
    private const PONTO = 'tjmt_sec';

    public function __construct(
        private ?CapSolver $captcha = null,
        private ?PdfTexto $pdf = null,
    ) {}

    public function nome(): string
    {
        return 'tjmt_sec';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! (bool) config('consultas.providers.tjmt_sec.habilitado', true)) {
            return $this->falha('retry', 'A emissão de certidões do TJMT ainda não está habilitada.');
        }

        $modalidade = SecModalidade::deSlug($slug);
        if ($modalidade === null) {
            return $this->falha('fatal', 'Modalidade de certidão do TJMT não reconhecida.');
        }

        $cpf = preg_replace('/\D/', '', (string) ($params['documento'] ?? $params['cpf'] ?? '')) ?? '';
        $nascimento = DataBr::parse(trim((string) ($params['birthdate'] ?? $params['data_nascimento'] ?? '')))?->format('d/m/Y');
        if (strlen($cpf) !== 11 || $nascimento === null) {
            return $this->falha('fatal', 'O TJMT exige CPF e data de nascimento da pessoa.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->falha('retry', 'A saída de rede para o TJMT está recusada pela operação.');
        }

        $token = $this->captcha()->resolverRecaptchaV3(
            (string) config('consultas.providers.tjmt_sec.recaptcha_chave', '6LcMi8woAAAAAAugqjQJZj_kvD50tTkHK2YNH3-U'),
            rtrim($this->origem(), '/').$modalidade->pagina(),
            'submit',
        );
        if (! $token) {
            return $this->falha('retry', 'O captcha do TJMT não foi resolvido.');
        }

        try {
            return $this->emitir($modalidade, $cpf, $nascimento, $token);
        } catch (ConnectionException) {
            return $this->falha('retry', 'O TJMT não respondeu à emissão da certidão.');
        }
    }

    private function emitir(SecModalidade $m, string $cpf, string $nascimento, string $token): RespostaProvider
    {
        $cliente = $this->cliente(new CookieJar);
        $imagem = $cliente()->get($this->api('/captcha?'.(int) (microtime(true) * 1000)));
        $cabecalhos = ['gToken' => $token, 'recaptchaToken' => $token, 'captcha-key' => (string) $imagem->header('Captcha-Key'),
            'captcha-answer' => '', 'certivaoNegativa' => 'false'];

        $pessoa = $cliente($cabecalhos)->get($this->api('/pessoa/consultar-documento'), [
            'documento' => $cpf, 'requerente' => $cpf, 'forcarAtualizacao' => 'false', 'consultaLocal' => 'false', 'dataNascimento' => $nascimento,
        ]);
        if ($recusa = $this->recusaSemVeredito($pessoa)) {
            return $recusa;
        }
        if (! $pessoa->successful() || ! is_array($pessoa->json())) {
            return $this->falha('retry', 'O TJMT não confirmou os dados da pessoa.');
        }
        if ($pessoa->json('result.comparacaoDataNascimento') === false) {
            return $this->falha('fatal', 'A data de nascimento informada não confere com o cadastro do TJMT. Nada foi cobrado.', true);
        }
        $nome = trim((string) $pessoa->json('result.nome'));
        if ($nome === '') {
            return $this->falha('fatal', 'O TJMT não identificou a pessoa por este CPF e data de nascimento. Nada foi cobrado.', true);
        }

        $cabecalhos['certivaoNegativa'] = 'true';

        return $m->grau === 1
            ? $this->primeiroGrau($m, $cliente, $cabecalhos, $cpf, $nome, $nascimento)
            : $this->segundoGrau($m, $cliente, $cabecalhos, $cpf, $nome);
    }

    private function primeiroGrau(SecModalidade $m, \Closure $cliente, array $cabecalhos, string $cpf, string $nome, string $nascimento): RespostaProvider
    {
        if ($m->tipo === 'eleitoral') {
            $corpo = ['CPFRequerido' => $cpf, 'tipoAcao' => [], 'tipoCertidao' => ['1'], 'NomeRequerido' => $nome, 'DataNascimento' => $nascimento];
            $homonimos = $cliente($cabecalhos)->post($this->api('/parte-homonima/verificar-partes-homonimas-eleitoral'), $corpo);
            if ($recusa = $this->recusaSemVeredito($homonimos)) {
                return $recusa;
            }
            if (! $homonimos->successful()) {
                return $this->falha('retry', 'O TJMT não concluiu a verificação de homônimos.');
            }
            $emissao = $cliente($cabecalhos)->post($this->api('/certidao/emitir-certidao-eleitoral-com-busca'), $corpo);
            $download = '/documento/obter-documento-da-certidao-eleitoral';
        } else {
            $emissao = $cliente($cabecalhos)->post($this->api('/certidao/emitir-certidao-negativa-com-busca'), [
                'documento' => $cpf, 'nomeParte' => $nome, 'tipoAcao' => [], 'tipoCertidao' => [$m->tipo === 'civel' ? '2' : '1'],
            ]);
            $download = '/documento/obter-documento';
        }

        if ($recusa = $this->recusaSemVeredito($emissao)) {
            return $recusa;
        }
        $hash = (string) $emissao->json('result.hash');
        if (! $emissao->successful() || $hash === '') {
            return $this->falha('retry', 'O TJMT não confirmou a emissão da certidão.');
        }

        return $this->documento($m, $cliente()->post($this->api($download), ['hash' => $hash]), $cpf);
    }

    private function segundoGrau(SecModalidade $m, \Closure $cliente, array $cabecalhos, string $cpf, string $nome): RespostaProvider
    {
        $corpo = ['requerente' => $nome, 'requerenteCpfCnpj' => $cpf, 'requerido' => $nome, 'requeridoCpfCnpj' => $cpf];
        $corpo += $m->tipo === 'eleitoral'
            ? ['idOpcaoCertidao' => 4, 'idTipoCertidao' => 3]
            : ['idOpcaoCertidao' => 1, 'idTipoCertidao' => $m->tipo === 'civel' ? 2 : 1, 'idTipoSituacaoProcesso' => 3];

        $emissao = $cliente($cabecalhos)->post($this->sec2('/certidao/emitir-certidao-negativa'), $corpo);
        if (! $emissao->successful() || ! is_array($emissao->json())) {
            return $this->falha('retry', 'O TJMT não respondeu à emissão da certidão de 2º grau.');
        }

        // Veredito explícito da origem: constam processos, e a negativa não sai.
        if ($emissao->json('sucesso') === false && $emissao->json('processos') === true) {
            return $this->sucesso([
                'grau' => $m->grau, 'tipo' => $m->tipo, 'veredito' => CertidaoTjmtDocumento::POSITIVA, 'sem_documento' => true,
                'mensagem_origem' => $this->textoLimpo((string) $emissao->json('mensagem')),
            ]);
        }

        $guid = (string) $emissao->json('certidao');
        if ($emissao->json('sucesso') !== true || $guid === '') {
            return $this->falha('retry', 'O TJMT não confirmou a emissão da certidão de 2º grau.');
        }

        return $this->documento($m, $cliente()->get($this->sec2('/certidao/obter-certidao-pdf'), ['idCertidao' => $guid]), $cpf);
    }

    /** Baixou o PDF: só vira `sucesso` se o documento disser exatamente o que foi pedido. */
    private function documento(SecModalidade $m, Response $resposta, string $cpf): RespostaProvider
    {
        $bytes = $resposta->successful() ? $resposta->body() : '';
        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', 'O TJMT não entregou o PDF da certidão.');
        }

        $doc = CertidaoTjmtDocumento::doTexto($this->pdf()->extrair($bytes));
        $validade = $doc->validade();

        if ($doc->grau() !== $m->grau || $doc->tipo() !== $m->tipo || $doc->veredito() === null
            || $doc->cpf() !== $cpf || $doc->nome() === '') {
            $mensagem = 'O TJMT entregou um documento que não confere com a certidão pedida (grau, tipo, CPF ou nome). Nada foi cobrado.';

            return new RespostaProvider('fatal', 422, ['motivo' => 'DOCUMENTO_DIVERGENTE', 'errors' => [$mensagem]], $mensagem,
                billable: false, price: $this->custo(), origemRespondeu: true);
        }

        return $this->sucesso([
            'grau' => $m->grau, 'tipo' => $m->tipo, 'veredito' => $doc->veredito(), 'sem_documento' => false,
            'numero' => $doc->numero(), 'nome_documento' => $doc->nome(), 'cpf_documento' => $doc->cpf(),
            'data_referencia' => $doc->dataReferencia(),
            'validade_dias' => $validade['dias'] ?? null, 'validade_uteis' => $validade['uteis'] ?? null,
            'quantidade_processos' => $doc->quantidadeProcessos(),
            'comprovante_bytes_base64' => base64_encode($bytes),
        ]);
    }

    /** `errorNumber: 99` (às vezes em HTTP 500): o SEC manda criar pedido — recusa SEM veredito. */
    private function recusaSemVeredito(Response $resposta): ?RespostaProvider
    {
        $json = $resposta->json();
        if (! is_array($json) || (int) ($json['errorNumber'] ?? 0) !== 99) {
            return null;
        }

        $recado = $this->textoLimpo((string) ($json['errorMessage'] ?? ''));

        return $this->falha('fatal', 'O TJMT não emite esta certidão online para este CPF e pede um pedido na Central de '
            .'Distribuição (pode haver processo ou homônimo). Isso não é veredito; nada foi cobrado.'
            .($recado !== '' ? " Recado do TJMT: {$recado}" : ''), true);
    }

    private function cliente(CookieJar $jar): \Closure
    {
        $origem = rtrim($this->origem(), '/');
        $proxy = Egresso::para(self::PONTO)->url();

        return fn (array $extra = []): PendingRequest => Http::withOptions(['cookies' => $jar] + ($proxy !== null ? ['proxy' => $proxy] : []))
            ->timeout((int) config('consultas.providers.tjmt_sec.timeout', 90))
            ->withHeaders($extra + [
                'User-Agent' => (string) config('consultas.providers.tjmt_sec.user_agent'),
                'Origin' => $origem, 'Referer' => $origem.'/', 'Accept' => 'application/json', 'Content-Type' => 'application/json',
            ]);
    }

    private function textoLimpo(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function api(string $caminho): string
    {
        return rtrim((string) config('consultas.providers.tjmt_sec.api', 'https://sec-api.tjmt.jus.br'), '/').$caminho;
    }

    private function sec2(string $caminho): string
    {
        return rtrim((string) config('consultas.providers.tjmt_sec.sec2', 'https://hellsgate.tjmt.jus.br/sec2gestao'), '/').$caminho;
    }

    private function origem(): string
    {
        return (string) config('consultas.providers.tjmt_sec.origem', 'https://sec.tjmt.jus.br');
    }

    private function custo(): float
    {
        return (float) config('consultas.providers.tjmt_sec.custo_captcha', 0.01);
    }

    private function captcha(): CapSolver
    {
        return $this->captcha ??= app(CapSolver::class);
    }

    private function pdf(): PdfTexto
    {
        return $this->pdf ??= app(PdfTexto::class);
    }

    /** @param  array<string, mixed>  $dados */
    private function sucesso(array $dados): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$dados]], billable: false, price: $this->custo(), origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, bool $origemRespondeu = false): RespostaProvider
    {
        return new RespostaProvider($status, $status === 'fatal' ? 422 : 503, ['errors' => [$mensagem]], $mensagem,
            billable: false, price: $origemRespondeu ? $this->custo() : 0.0, origemRespondeu: $origemRespondeu ?: null);
    }
}
