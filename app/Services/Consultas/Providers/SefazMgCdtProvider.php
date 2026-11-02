<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\SefazMg\SefazMgSessao;
use App\Support\Documento;
use Illuminate\Support\Facades\Http;

/**
 * CDT — Certidão de Débitos Tributários da SEFAZ-MG, emitida DIRETO no portal do órgão.
 *
 * Origem pública e gratuita (`billable: false`, `price: 0.0` são declaração, não omissão), atrás de
 * um login por **certificado A1 via mTLS** que o `SefazMgSessao` resolve. Contrato medido em
 * `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
 *
 * 🔴 **CONSULTAR É EMITIR.** Cada chamada gera uma certidão real, com código de autenticidade
 * próprio e 90 dias de validade — repetir a mesma consulta devolve um código NOVO, não o anterior.
 * Não existe dry-run nesta origem, e por isso não há sonda "só para conferir" em lugar nenhum deste
 * caminho: a chamada que roda é a que o cliente pagou.
 *
 * 🟢 **Uma chamada entrega tudo**: o veredito, os dados do alvo e o **PDF inteiro em base64**, no
 * mesmo corpo (~350 KB). Não há segunda requisição de download nem URL temporária que expira — o
 * que evita a classe de bug do WebCidadão, onde o PDF só existia dentro da sessão que o emitiu.
 */
class SefazMgCdtProvider implements ConsultaProvider
{
    /** Os três alvos que o portal aceita, cada um com sua porta. */
    private const TIPOS = ['cnpj', 'cpf', 'ie'];

    /** Resolvida no primeiro uso — ver a nota de boot em `SefazMgSessao`. */
    public function __construct(private ?SefazMgSessao $sessao = null) {}

    private function sessao(): SefazMgSessao
    {
        return $this->sessao ??= app(SefazMgSessao::class);
    }

    public function nome(): string
    {
        return 'sefaz_mg_cdt';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array($tipo, self::TIPOS, true) || $documento === '') {
            return $this->falha('fatal', 400, 'A consulta ao CDT precisa de CNPJ, CPF ou inscrição estadual.');
        }

        $token = $this->sessao()->token();

        if ($token === null) {
            // Não é falha do alvo: ou não há certificado configurado, ou o portal não deixou
            // entrar. `retry` devolve o dinheiro e deixa a fonte ser retestada sozinha.
            return $this->falha('retry', 401, 'Não foi possível autenticar no portal da SEFAZ-MG com o certificado digital.');
        }

        $resposta = $this->chamar($token, $tipo, $documento);

        // Token de 5 minutos pode vencer no meio de um lote longo. Um `401` aqui é isso, não um
        // problema do alvo: joga fora o token guardado e refaz o login UMA vez.
        if (($params['somente_um_ato'] ?? false) !== true
            && $resposta !== null && in_array($resposta->status(), [401, 419], true)) {
            $token = $this->sessao()->token(forcarNovo: true);

            if ($token === null) {
                return $this->falha('retry', 401, 'A sessão no portal da SEFAZ-MG expirou e não foi possível reabri-la.');
            }

            $resposta = $this->chamar($token, $tipo, $documento);
        }

        if ($resposta === null) {
            return $this->falha('retry', 0, 'O portal da SEFAZ-MG não respondeu.');
        }

        return $this->classificar($resposta, $tipo, $documento);
    }

    private function chamar(string $token, string $tipo, string $documento): ?\Illuminate\Http\Client\Response
    {
        $base = rtrim((string) config('consultas.providers.sefaz_mg.base_url', 'https://cdt.fazenda.mg.gov.br'), '/');

        try {
            return Http::withToken($token)
                ->withHeaders(['Accept' => 'application/json'])
                ->timeout((int) config('consultas.providers.sefaz_mg.timeout', 45))
                ->get("{$base}/api/consultar/{$tipo}/{$documento}");
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function classificar(\Illuminate\Http\Client\Response $resposta, string $tipo, string $documento): RespostaProvider
    {
        $corpo = (array) ($resposta->json() ?? []);
        $http = $resposta->status();

        if ($resposta->successful() && ($corpo['situacao'] ?? '') !== '') {
            return new RespostaProvider('sucesso', $http, $this->raw($corpo, $tipo, $documento), billable: false, price: 0.0);
        }

        $mensagem = trim((string) ($corpo['message'] ?? ''));

        // 🔴 `403 Erro de permissão` = CDT restrita ao contribuinte. Regra publicada pela SEFAZ-MG:
        // terceiro emite sem login a Negativa e a Positiva com efeito de negativa; a Positiva só
        // sai para o próprio contribuinte (sigilo fiscal, certificado digital no SIARE). Bate com
        // tudo o que foi medido: CEMIG/Piumhi/CAFE UTAM emitem; BB, MARBOI e a Transportes Bem
        // Vindo (que no RS também não tem negativa para terceiro) dão 403, inclusive à mão no
        // portal. É resposta do órgão sobre o alvo — `sucesso`, sem PDF e sem afirmar o débito.
        if ($http === 403) {
            return new RespostaProvider('sucesso', $http, [
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $mensagem,
            ], billable: false, price: 0.0);
        }

        if ($http === 400) {
            return $this->falha('fatal', $http, $mensagem !== ''
                ? "A SEFAZ-MG não aceitou o documento informado: {$mensagem}"
                : 'A SEFAZ-MG não aceitou o documento informado.');
        }

        // Resto (5xx, corpo irreconhecível, `200` sem `situacao`): instabilidade. Nunca "nada
        // consta" — afirmar regularidade a partir de resposta que não sabemos ler é o erro que a
        // casa já pagou caro em fonte de lista.
        return $this->falha('retry', $http, 'O portal da SEFAZ-MG respondeu num formato não reconhecido.');
    }

    /**
     * O `raw` que a Fonte normaliza.
     *
     * 🔴 O PDF sai de `certidao.conteudo` e sobe para `certidao_pdf_base64`, e o bloco `certidao`
     * original é DESCARTADO: 350 KB de base64 viajando dentro do `raw` acabariam em log, em dump de
     * exceção e em memória do worker sem servir a nada. Quem arquiva o arquivo é o job, que lê a
     * chave achatada e a apaga do bloco antes de persistir.
     */
    private function raw(array $corpo, string $tipo, string $documento): array
    {
        $pdf = (string) data_get($corpo, 'certidao.conteudo', '');
        $bytes = $pdf !== '' ? base64_decode($pdf, true) : false;

        return [
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            'situacao' => (string) ($corpo['situacao'] ?? ''),
            'codigo_autenticidade' => (string) ($corpo['codigoAutenticidade'] ?? ''),
            'data_emissao' => (string) ($corpo['dataEmissao'] ?? ''),
            'data_validade' => (string) ($corpo['dataValidade'] ?? ''),
            'identificacao' => (string) ($corpo['identificacao'] ?? ''),
            'tipo_identificacao' => (string) ($corpo['tipoIdentificacao'] ?? ''),
            'nome' => (string) ($corpo['nomeIdentificacao'] ?? ''),
            // ⚠️ Veio `"-"` até para a CEMIG. Não serve para enriquecer a ficha enquanto não
            // aparecer um caso com valor de verdade.
            'inscricao_estadual' => (string) ($corpo['inscricaoEstadual'] ?? ''),
            // Chave AUSENTE e lista vazia não são a mesma coisa: sem a relação não se afirma que
            // não há débito. `null` preserva a diferença; `[]` a apagaria.
            'debitos' => array_key_exists('debitos', $corpo) ? (array) $corpo['debitos'] : null,
            'certidao_nome_arquivo' => (string) data_get($corpo, 'certidao.nomeArquivo', ''),
            'certidao_pdf_base64' => $pdf !== '' ? $pdf : null,
            'certidao_pdf_sha256' => is_string($bytes) && $bytes !== '' ? hash('sha256', $bytes) : null,
        ];
    }

    private function falha(string $status, int $http, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: 0.0);
    }
}
