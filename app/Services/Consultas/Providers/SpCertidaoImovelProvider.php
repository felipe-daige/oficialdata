<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento;
use App\Services\Rpa\RpaClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Certidão de IPTU de São Paulo ("Certidão Conjunta de Débitos de Tributos Imobiliários"), pelo
 * formulário ANÔNIMO do DUC, via robô (`/sp-iptu/certidao`, Chrome honesto com a aba viva).
 *
 * Medido em 27/11/2026 com emissão real (nº 0002665489-2026). Contrato:
 * `docs/provedores/prefeituras/sp-certidao-imovel.md`. Cada emissão passa por dois captchas de
 * imagem que este provider resolve no 2Captcha e devolve ao robô:
 *  - `form`: o do formulário, 4 caracteres;
 *  - `f5`: o desafio de imagem da F5 depois do Emitir, 6 caracteres. Aparece para QUALQUER
 *    visitante (o Felipe viu o mesmo no navegador de casa), não só para o nosso IP.
 * O CapSolver errou letras nos dois; o 2Captcha (com tamanho e maiúsculas) acertou.
 *
 * 🔴 A F5 da Prodam pune insistência (Ruling M do DUC). Por isso: teto por tipo de captcha, teto de
 * emissões por hora, leitura de tamanho errado nunca enviada, e nada de reabrir a aba dentro da
 * mesma consulta. O que sobrar vira `retry` sem cobrança.
 */
class SpCertidaoImovelProvider implements ConsultaProvider
{
    private const LIMITE = 'sp-iptu-certidao';

    private const TRAVA = 'sp-iptu-certidao-emissao';

    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private TwoCaptcha $captcha = new TwoCaptcha,
    ) {}

    public function nome(): string
    {
        return 'sp_certidao_anonima';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $sql = preg_replace('/\D/', '', (string) ($params['inscricao'] ?? '')) ?? '';
        $contexto = [
            'inscricao' => trim((string) ($params['inscricao_informada'] ?? '')) ?: $sql,
            'municipio' => trim((string) ($params['municipio'] ?? '')) ?: 'São Paulo',
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))) ?: 'SP',
        ];

        if (strlen($sql) !== 11) {
            return $this->falha('fatal', 400, 'Consulta sem o SQL do imóvel (11 dígitos).');
        }

        // 🔴 Uma emissão de SP por vez na aplicação inteira: o robô só tem uma vaga. Sem a trava, um
        // lote com dois imóveis de SP em workers paralelos fazia o segundo bater em "já há uma
        // certidão de SP em andamento". Quem não consegue a vez a tempo volta `retry`.
        $prazoTotal = max(60, (int) config('rpa.sp_iptu.prazo_total', 420));

        try {
            return Cache::lock(self::TRAVA, $prazoTotal + 30)->block(
                max(0, (int) config('rpa.sp_iptu.espera_vez', 120)),
                fn () => $this->emitir($sql, $contexto, $prazoTotal),
            );
        } catch (LockTimeoutException) {
            return $this->falha('retry', 423, 'Outra certidão de São Paulo está sendo emitida. A certidão será tentada de novo.');
        }
    }

    /** @param array<string, string> $contexto */
    private function emitir(string $sql, array $contexto, int $prazoTotal): RespostaProvider
    {
        $porHora = max(1, (int) config('rpa.sp_iptu.max_por_hora', 20));

        if (RateLimiter::tooManyAttempts(self::LIMITE, $porHora)) {
            return $this->falha('retry', 429, 'Limite de emissões por hora na Prefeitura de São Paulo atingido. A certidão será tentada de novo.');
        }

        RateLimiter::hit(self::LIMITE, 3600);

        $tetos = [
            'form' => max(1, (int) config('rpa.sp_iptu.tentativas_form', 3)),
            'f5' => max(1, (int) config('rpa.sp_iptu.tentativas_f5', 3)),
        ];
        $usados = ['form' => 0, 'f5' => 0];
        $inicio = now()->getTimestamp();

        $resposta = $this->rpa->spIptuCertidao($sql);

        while (($resposta['estado'] ?? null) === 'CAPTCHA_PENDENTE') {
            $sessao = (string) ($resposta['sessao'] ?? '');
            $tipo = ($resposta['tipo'] ?? '') === 'f5' ? 'f5' : 'form';

            if ($usados[$tipo] >= $tetos[$tipo]) {
                return $this->abandonar($sessao, $tipo === 'f5'
                    ? 'O desafio de segurança da Prefeitura de São Paulo não foi vencido. A certidão será tentada de novo.'
                    : 'O código da imagem da Prefeitura de São Paulo não foi aceito. A certidão será tentada de novo.');
            }

            // Até 7 chamadas ao robô: o total precisa caber no `--timeout` do worker.
            if (now()->getTimestamp() - $inicio >= $prazoTotal) {
                return $this->abandonar($sessao, 'A emissão na Prefeitura de São Paulo passou do prazo. A certidão será tentada de novo.');
            }

            $tamanho = (int) ($resposta['tamanhoEsperado'] ?? ($tipo === 'f5' ? 6 : 4));
            $codigo = $this->captcha->resolverImagem((string) ($resposta['imagemBase64'] ?? ''), [
                'case' => true, 'min' => $tamanho, 'max' => $tamanho,
            ]);
            $codigo = trim((string) $codigo);

            // Leitura de outro tamanho é recusa certa: responder gastaria uma rodada na F5 à toa.
            if ($codigo === '' || mb_strlen($codigo) !== $tamanho) {
                return $this->abandonar($sessao, 'O código da imagem da Prefeitura de São Paulo não foi lido. A certidão será tentada de novo.');
            }

            $usados[$tipo]++;
            $resposta = $this->rpa->spIptuResponder($sessao, $codigo);
        }

        return $this->traduzir($resposta, $sql, $contexto);
    }

    /**
     * Desiste com a aba ainda aberta no robô: fecha-a na hora (senão a única vaga de SP fica presa
     * até o TTL de 3 min) e devolve `retry`.
     */
    private function abandonar(string $sessao, string $mensagem): RespostaProvider
    {
        if ($sessao !== '') {
            $this->rpa->spIptuEncerrar($sessao);
        }

        return $this->falha('retry', 0, $mensagem);
    }

    /** @param array<string, string> $contexto */
    private function traduzir(array $resposta, string $sql, array $contexto): RespostaProvider
    {
        $estado = (string) ($resposta['estado'] ?? '');

        if ($estado === 'VAZIO') {
            $mensagem = trim((string) ($resposta['mensagem'] ?? ''));

            // SP não emite certidão positiva pela internet: a tela "Não foi possivel emitir a
            // certidão... O débito pode estar no SQL informado ou no SQL ascendente" (medida em
            // 28/11/2026) é a resposta sobre ESTE imóvel. Resposta conclusiva, sem documento.
            if (($resposta['motivo'] ?? null) === 'DEBITO') {
                return new RespostaProvider('sucesso', 200, $contexto + [
                    'emitida' => false,
                    'status' => 'Positiva',
                    'mensagem' => $mensagem,
                ], $mensagem, billable: false, price: 0.0, origemRespondeu: true);
            }

            // Medidos em 28/11/2026: "SQL informado não existe na Base" (dígito certo, lote que não
            // existe) e "Setor Quadra Lote informado incorretamente" (dígito errado; a fonte já
            // recusa antes, mas o diálogo diz o mesmo: não há imóvel com este SQL).
            if (preg_match('/n[ãa]o (encontrad|localizad|cadastrad|existe)|inexistente|informado incorretamente/iu', $mensagem) === 1) {
                return new RespostaProvider('nao_encontrado', 200, $contexto + ['mensagem' => $mensagem], $mensagem,
                    billable: false, price: 0.0, origemRespondeu: true);
            }

            // A prefeitura respondeu sobre ESTE SQL com uma frase que não conhecemos: repetir dá o
            // mesmo, e a recusa de um alvo não pode votar como queda e derrubar a fonte para as
            // outras cidades.
            return $this->falha('retry', 200, $mensagem !== ''
                ? "A Prefeitura de São Paulo não emitiu a certidão: {$mensagem}"
                : 'A Prefeitura de São Paulo não emitiu a certidão e não disse o motivo.',
                origemRespondeu: true, semRetentativa: true);
        }

        if ($estado !== 'SUCESSO') {
            Log::info('sp_certidao_anonima: robô sem certidão', ['codigo' => $resposta['codigo'] ?? null]);

            return $this->falha('retry', (int) ($resposta['http'] ?? 0), 'O robô da certidão de São Paulo não concluiu a emissão. A certidão será tentada de novo.');
        }

        $bytes = base64_decode((string) ($resposta['pdfBase64'] ?? ''), true) ?: '';

        // `%PDF` separa documento de página de erro: HTML gravado como certidão seria papel falso.
        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', 200, 'A Prefeitura de São Paulo concluiu a emissão, mas o arquivo da certidão não veio.');
        }

        $documento = CertidaoImovelSpDocumento::deTexto((string) ($resposta['texto'] ?? ''));

        // 🔴 Documento de outro imóvel nunca é entregue: o comprador levaria a certidão do vizinho.
        if ($documento->sql() !== $sql) {
            Log::warning('sp_certidao_anonima: certidão de outro SQL', ['pedido' => $sql, 'documento' => $documento->sql()]);

            return $this->falha('retry', 200, 'A certidão devolvida pela Prefeitura de São Paulo é de outro imóvel (SQL diferente).');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $documento->situacao() === 'REGULAR' ? 'Negativa' : null,
                'numero_certidao' => $documento->numero(),
                'codigo_autenticidade' => $documento->codigoAutenticidade(),
                'emissao_data' => $documento->emissao(),
                'data_validade' => $documento->validade(),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $documento->texto(),
            ],
            billable: false,
            price: 0.0,
            origemRespondeu: true,
        );
    }

    private function falha(
        string $status,
        int $http,
        string $mensagem,
        ?bool $origemRespondeu = null,
        bool $semRetentativa = false,
    ): RespostaProvider {
        return new RespostaProvider($status, $http, ['mensagem' => $mensagem], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu, semRetentativa: $semRetentativa);
    }
}
