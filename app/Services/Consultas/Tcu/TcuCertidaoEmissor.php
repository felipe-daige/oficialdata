<?php

namespace App\Services\Consultas\Tcu;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Emite a certidão OFICIAL do TCU (licitantes inidôneos / responsáveis inabilitados) e devolve o
 * PDF em bytes.
 *
 * É o mesmo diferencial que o `CnjCertidaoEmissor` trouxe para a improbidade: sem isto o caminho
 * nativo entrega o veredito certo e um comprovante AUTORADO POR NÓS, enquanto a revenda
 * InfoSimples entregava o documento do próprio órgão. Quem paga uma certidão quer a peça com o
 * código de controle do TCU, conferível em `certidoes.apps.tcu.gov.br` — não o nosso render.
 *
 * 🔴 **Falha aqui NÃO invalida a consulta.** O veredito já veio do endpoint de responsáveis; a
 * emissão é um segundo caminho, com captcha, que pode cair sozinho. Devolve `erro` preenchido, o
 * provider segue `sucesso` e o `ProcessarConsultaJob` cai no comprovante sintético — mesma
 * degradação do CNJ. Nunca lança.
 *
 * Fluxo medido ao vivo em 2026-09-05 (três chamadas, todas públicas e gratuitas):
 *
 *  1. `GET {base}/captcha` → desafio Altcha (prova de trabalho, ver `AltchaPow`);
 *  2. `POST {base}/certidoes/{licitantes-inidoneos|processos}/{pessoa-juridica|pessoa-fisica}` (corpo
 *     `{cnpj|cpf, captcha, nome}`) ou `POST {base}/certidoes/inabilitados` (corpo `{cpf, …}`)
 *     → `dadosCertidao` com `codigoControle`, `dataEmissao`, `dataValidade` e `modeloCertidao`
 *     (`NEGATIVA`/`POSITIVA`; na de processos, `POSITIVA_COM_EFEITO_NEGATIVA` = consta em
 *     processos sem pendência);
 *  3. `GET {base}/certidoes/{tipo}/{codigoControle}?download=true` → o PDF.
 *
 * ⚠️ Sem captcha válido o passo 2 devolve `412 captchaInvalidoException`, e o mesmo payload não
 * serve duas vezes (`412 captchaExpirou`) — cada certidão paga seu próprio PoW.
 */
class TcuCertidaoEmissor
{
    /**
     * Família de certidão no portal, por número nosso (1 e 2 são o `tipo_relacao` da revenda).
     *
     * - `emite`: caminho do POST de emissão;
     * - `baixa`: família do download — ⚠️ nas contas irregulares o nome é OUTRO
     *   (`contas-julgadas-irregulares…` emite, `contas-irregulares/{codigo}` baixa: medido no bundle
     *   do portal e ao vivo em 2026-09-29);
     * - `por_pessoa`: a rota de emissão termina em `/pessoa-juridica` ou `/pessoa-fisica`;
     * - `so_cpf`: cadastro de PESSOA — CNPJ devolveria 4xx, então nem gasta o PoW.
     */
    private const FAMILIAS = [
        1 => ['emite' => 'licitantes-inidoneos', 'baixa' => 'licitantes-inidoneos', 'por_pessoa' => true, 'so_cpf' => false],
        2 => ['emite' => 'inabilitados', 'baixa' => 'inabilitados', 'por_pessoa' => false, 'so_cpf' => true],
        // Certidão de Processos (`tcu_cnp`, 2026-09-29).
        3 => ['emite' => 'processos', 'baixa' => 'processos', 'por_pessoa' => true, 'so_cpf' => false],
        // Contas julgadas irregulares (`tcu_contas_irregulares`, 2026-09-29).
        4 => ['emite' => 'contas-julgadas-irregulares', 'baixa' => 'contas-irregulares', 'por_pessoa' => true, 'so_cpf' => false],
        // A mesma, para fins eleitorais (`tcu_contas_irregulares_eleitoral`, 2026-09-29).
        5 => ['emite' => 'contas-julgadas-irregulares-com-implicacoes-eleitorais', 'baixa' => 'contas-irregulares', 'por_pessoa' => false, 'so_cpf' => true],
    ];

    public const PROCESSOS = 3;

    public const CONTAS_IRREGULARES = 4;

    public const CONTAS_IRREGULARES_ELEITORAL = 5;

    public function __construct(private AltchaPow $pow = new AltchaPow) {}

    /**
     * @param  int  $tipoRelacao  chave de {@see self::FAMILIAS} (1 inidôneos · 2 inabilitados · 3 processos · 4 contas irregulares · 5 contas irregulares p/ fins eleitorais)
     * @param  string  $chaveDoc  `cpf` ou `cnpj` (como a fonte resolveu o alvo)
     * @return array{codigo: ?string, emissao: ?string, validade: ?string, modelo: ?string, pdf_base64: ?string, erro: ?string}
     */
    public function emitir(int $tipoRelacao, string $chaveDoc, string $doc, string $base, int $timeout): array
    {
        $familia = self::FAMILIAS[$tipoRelacao] ?? null;

        if ($familia === null) {
            return $this->falha("tipo_relacao sem certidão no portal: {$tipoRelacao}");
        }

        // Cadastro de PESSOA (inabilitados, fins eleitorais): o portal só expõe a rota de CPF.
        // Pedir com CNPJ devolveria 4xx — melhor não gastar o PoW.
        if ($familia['so_cpf'] && $chaveDoc !== 'cpf') {
            return $this->falha("certidão {$familia['emite']} só existe para CPF");
        }

        $base = rtrim($base, '/');

        try {
            $desafio = Http::timeout($timeout)->acceptJson()->get("{$base}/captcha");
        } catch (\Throwable $e) {
            return $this->falha('captcha inalcançável: '.$e->getMessage());
        }

        if (! $desafio->successful() || ! is_array($desafio->json())) {
            return $this->falha('captcha não veio: HTTP '.$desafio->status());
        }

        $captcha = $this->pow->resolver(
            (array) $desafio->json(),
            max(5, (int) config('consultas.providers.tcu_certidoes.pow_teto_segundos', 45)),
        );

        if ($captcha === null) {
            return $this->falha('prova de trabalho do captcha não fechou no orçamento');
        }

        $url = $familia['por_pessoa']
            ? "{$base}/certidoes/{$familia['emite']}/".($chaveDoc === 'cnpj' ? 'pessoa-juridica' : 'pessoa-fisica')
            : "{$base}/certidoes/{$familia['emite']}";

        try {
            $emissao = Http::timeout($timeout)->acceptJson()->asJson()->post($url, [
                $chaveDoc => $doc,
                'captcha' => $captcha,
                'nome' => '',
            ]);
        } catch (\Throwable $e) {
            return $this->falha('emissão inalcançável: '.$e->getMessage());
        }

        if (! $emissao->successful()) {
            return $this->falha('emissão recusada: HTTP '.$emissao->status().' '.mb_substr($emissao->body(), 0, 160));
        }

        $dados = (array) ($emissao->json('dadosCertidao') ?? []);
        $codigo = trim((string) ($dados['codigoControle'] ?? ''));

        if ($codigo === '') {
            return $this->falha('emissão sem codigoControle');
        }

        $resultado = [
            'codigo' => $codigo,
            'emissao' => $this->iso($dados['dataEmissao'] ?? null),
            'validade' => $this->iso($dados['dataValidade'] ?? null),
            'modelo' => is_string($dados['modeloCertidao'] ?? null) ? $dados['modeloCertidao'] : null,
            'nome' => is_string($dados['nome'] ?? null) ? $dados['nome'] : null,
            'pdf_base64' => null,
            'erro' => null,
        ];

        try {
            $pdf = Http::timeout($timeout)->get("{$base}/certidoes/{$familia['baixa']}/{$codigo}", ['download' => 'true']);
        } catch (\Throwable $e) {
            $resultado['erro'] = 'download inalcançável: '.$e->getMessage();

            return $this->avisado($resultado);
        }

        $corpo = $pdf->body();

        // O Content-Type do download é `application/octet-stream`: quem diz que é PDF são os bytes.
        if (! $pdf->successful() || ! str_starts_with($corpo, '%PDF')) {
            $resultado['erro'] = sprintf('download não devolveu PDF (HTTP %d, %d bytes)', $pdf->status(), strlen($corpo));

            return $this->avisado($resultado);
        }

        $resultado['pdf_base64'] = base64_encode($corpo);

        return $resultado;
    }

    /** "05/09/2026" da origem em ISO; qualquer outra forma vira `null`. */
    private function iso(mixed $data): ?string
    {
        return is_string($data) && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $data, $m) === 1
            ? "{$m[3]}-{$m[2]}-{$m[1]}"
            : null;
    }

    /** @return array{codigo: null, emissao: null, validade: null, modelo: null, pdf_base64: null, erro: string} */
    private function falha(string $motivo): array
    {
        Log::warning('tcu: certidão oficial não emitida', ['motivo' => $motivo]);

        return ['codigo' => null, 'emissao' => null, 'validade' => null, 'modelo' => null, 'pdf_base64' => null, 'erro' => $motivo];
    }

    /**
     * Certidão emitida (com código de controle) mas sem o PDF em mãos: o código já vale, e o
     * comprovante sintético cobre o papel. Registra sem apagar o que deu certo.
     *
     * @param  array{codigo: ?string, emissao: ?string, validade: ?string, modelo: ?string, pdf_base64: ?string, erro: ?string}  $resultado
     * @return array{codigo: ?string, emissao: ?string, validade: ?string, modelo: ?string, pdf_base64: ?string, erro: ?string}
     */
    private function avisado(array $resultado): array
    {
        Log::warning('tcu: certidão emitida sem PDF', [
            'codigo' => $resultado['codigo'],
            'motivo' => $resultado['erro'],
        ]);

        return $resultado;
    }
}
