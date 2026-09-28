<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatTrt2Documento;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CEAT do acervo FÍSICO do TRT2 (Grande SP e Baixada), no sistema próprio do tribunal
 * (`aplicacoes10.trt2.jus.br/certidao_trabalhista_eletronica`). Medido em 2026-09-28: SEM captcha,
 * responde ao IPv4 da VPS, três passos na mesma sessão:
 *
 *   1) GET  …/index/solicitacao                 -> cookie da sessão
 *   2) POST …/index/solicitacao  (form)          -> 302 para imprimecertidao
 *   3) GET  …/index/imprimecertidao              -> "Certidão gerada com sucesso!"
 *   4) GET  …/index/recuperarcertidao            -> PDF (attachment)
 *
 * 🔴 O formulário EXIGE o nome (razão social/nome), além do documento: a origem pesquisa pelos dois
 * e separa na certidão o que achou pela raiz do CNPJ do que achou só pelo nome.
 */
class CeatTrt2FisicoProvider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public const PONTO = 'trt2_ceat_fisico';

    public function nome(): string
    {
        return 'ceat_trt2_fisico';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $nome = trim((string) ($params['nome'] ?? ''));

        if (! Documento::valido($documento) || $nome === '') {
            return $this->resposta('fatal', 'A CEAT física do TRT2 exige CPF/CNPJ válido e o nome do consultado. Nada foi cobrado.');
        }

        $base = rtrim((string) config('consultas.providers.ceat_trt2_fisico.base', 'https://aplicacoes10.trt2.jus.br'), '/')
            .'/certidao_trabalhista_eletronica/public/index.php/index';
        $jar = new CookieJar;
        $http = fn () => Egresso::para(self::PONTO)->aplicar(Http::timeout((int) config('consultas.providers.ceat_trt2_fisico.timeout', 120))
            ->withOptions(['cookies' => $jar])
            ->withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'pt-BR,pt;q=0.9', 'Referer' => $base.'/solicitacao']));

        if ($this->chamar(fn () => $http()->get($base.'/solicitacao'))?->successful() !== true) {
            return $this->resposta('retry', 'O TRT2 não abriu o formulário da certidão.');
        }

        $envio = $this->chamar(fn () => $http()->withoutRedirecting()->asForm()->post($base.'/solicitacao', [
            'tipoDocumentoPesquisado' => strlen($documento) === 11 ? '1' : '2',
            'numeroDocumentoPesquisado' => (string) Documento::formatar($documento),
            'nomePesquisado' => $nome,
            'jurisdicao' => '0',
            'periodo' => '1',
            'data_inicial' => '',
            'data_final' => '',
            'submit' => '',
        ]));

        if ($envio === null || ! str_contains((string) $envio->header('Location'), 'imprimecertidao')) {
            Log::info('ceat-trt2: pedido não aceito', ['http' => $envio?->status()]);

            return $this->resposta('retry', 'O TRT2 não aceitou o pedido da certidão agora.');
        }

        $this->chamar(fn () => $http()->get($base.'/imprimecertidao'));
        $pdf = $this->chamar(fn () => $http()->get($base.'/recuperarcertidao'));

        if ($pdf === null || ! str_contains((string) $pdf->header('Content-Type'), 'pdf')) {
            return $this->resposta('retry', 'O TRT2 gerou a certidão, mas não a entregou agora.');
        }

        $doc = CeatTrt2Documento::dePdf($pdf->body());

        if (! $doc->ehCertidao()) {
            return $this->resposta('retry', 'O TRT2 devolveu um documento que não pôde ser lido.');
        }

        return $this->resposta('sucesso', null, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'certidao_numero' => $doc->numero(),
            'emissao_data' => $doc->emissao(),
            'data_validade' => $doc->validade(),
            'trt' => 2,
            'acervo' => 'fisico',
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'total_declarado' => count($doc->processosPeloDocumento()),
            'processos_por_nome' => count($doc->processosPeloNome()),
            'processos_por_vara' => array_values(array_filter([
                ['vara' => 'Encontrados pelo documento', 'processos' => $doc->processosPeloDocumento()],
                ['vara' => 'Encontrados só pelo nome (pode ser homônimo)', 'processos' => $doc->processosPeloNome()],
            ], fn (array $g) => $g['processos'] !== [])),
            'comprovante_bytes_base64' => base64_encode($pdf->body()),
        ]);
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        try {
            return $chamada();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = []): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $status === 'sucesso' ? true : null,
        );
    }
}
