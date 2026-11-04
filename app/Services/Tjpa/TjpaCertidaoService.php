<?php

namespace App\Services\Tjpa;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Certidão judicial do TJPA por robô nosso — a orquestração das 5 rotas do contêiner.
 *
 * Contrato medido: `docs/provedores/tjpa/certidoes.md` (§9 o portão, §10 o nível A).
 *
 * 🔴 **O hCaptcha é vencido DENTRO da aba do robô, e este serviço só diz onde clicar.** Comprar o
 * token pronto deixou de ser alternativa: em 2026-11-03 CapSolver e 2Captcha tiraram o hCaptcha do
 * catálogo, e o endpoint legado que sobra responde "Workers could not solve" por não ter fila
 * atrás. Mesmo antes disso, token de farm carregava o IP e o navegador de quem resolveu e a origem
 * recusava. Aqui o serviço externo só OLHA a imagem e aponta onde clicar.
 *
 * 🔴 **A forma do desafio é da RODADA, não da origem.** O mesmo sitekey do TJPA serviu quatro
 * enunciados diferentes em oito giros gratuitos. O contêiner diz, em `forma`, se veio `grade`
 * (índices, `classificarGrade`) ou `canvas` (coordenadas, `resolverCoordenadas`), e a escolha é
 * feita a cada volta do laço.
 *
 * ```
 * abrir ──▶ desafio ──▶ classificar (2Captcha) ──▶ responder ──────────┐
 *   ▲                                                                   │
 *   └──────────────────── outra rodada ─────────────────────────────────┘
 *                                   │ TOKEN
 *                                   ▼
 *                         pesquisar ──▶ emitir
 * ```
 *
 * ⚠️ **O veredito é da ORIGEM.** `temProcesso` sai do campo `erro` dela: `0` devolve o PDF com fé
 * pública, `1` devolve mensagem nomeada e prazo de 5 dias úteis. Este serviço não interpreta nem
 * decide positiva × negativa — a própria origem resolve o tipo final (pede-se um grupo, volta o
 * tipo).
 */
class TjpaCertidaoService
{
    /**
     * Teto de rodadas de captcha.
     *
     * Medido: 2 rodadas no caso bom, 4 no ruim. 6 dá folga sem virar torneira — cada rodada é uma
     * classificação paga (USD 0,0045), e girar o desafio para fugir do enunciado adversário é de
     * graça e acontece dentro do contêiner, sem consumir rodada daqui.
     */
    private const MAXIMO_RODADAS = 6;

    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?TwoCaptcha $captcha = null,
    ) {}

    /**
     * Emite uma certidão e devolve o desfecho da ORIGEM.
     *
     * @param  array<string, string>  $campos  campos extras do formulário, por `formcontrolname`
     * @return array<string, mixed>
     */
    public function emitir(
        string $documento,
        string $tipoPessoa = 'CNPJ',
        string $razaoSocial = '',
        string $natureza = '',
        string $tipoCertidao = '',
        ?string $nascimento = null,
        array $campos = [],
    ): array {
        $abertura = $this->rpa->tjpaCertidaoAbrir($documento, $tipoPessoa, $nascimento);
        $sessao = (string) ($abertura['sessao'] ?? '');

        if ($sessao === '') {
            throw new RuntimeException('o contêiner não devolveu sessão do TJPA');
        }

        $rodadas = 0;

        try {
            $rodadas = $this->vencerCaptcha($sessao);

            $this->rpa->tjpaCertidaoPesquisar($sessao);

            $saida = $this->rpa->tjpaCertidaoEmitir($sessao, $razaoSocial, $natureza, $tipoCertidao, $campos);
            $saida['rodadas_captcha'] = $rodadas;

            Log::info('tjpa: certidão emitida', [
                'documento' => $documento,
                'tem_processo' => $saida['temProcesso'] ?? null,
                'codigo' => $saida['codigoValidacao'] ?? null,
                'rodadas' => $rodadas,
            ]);

            return $saida;
        } finally {
            // 🔴 Sempre devolver a aba. O varredor do contêiner cobre o esquecimento, mas até lá
            // um Chrome fica vivo dentro de 1 g de VPS e o teto de sessões (2) trava o próximo
            // pedido — numa fila, isso vira indisponibilidade que ninguém explica.
            try {
                $this->rpa->tjpaCertidaoDescartar($sessao);
            } catch (\Throwable $e) {
                Log::warning('tjpa: não consegui descartar a sessão', ['sessao' => $sessao, 'erro' => $e->getMessage()]);
            }
        }
    }

    /**
     * Roda o laço do captcha até o token. Devolve quantas rodadas foram PAGAS.
     *
     * 🔴 `rodadas` conta classificações, não voltas do laço: rodada em que o serviço não devolveu
     * resposta não é cobrada, e contá-la daria um relatório de custo mentiroso.
     */
    private function vencerCaptcha(string $sessao): int
    {
        $pagas = 0;

        for ($rodada = 1; $rodada <= self::MAXIMO_RODADAS; $rodada++) {
            $desafio = $this->rpa->tjpaCertidaoDesafio($sessao);

            if ($desafio['pronto'] ?? false) {
                Log::info('tjpa: hCaptcha vencido na própria aba', ['rodadas' => $pagas]);

                return $pagas;
            }

            $imagem = (string) ($desafio['imagem'] ?? '');
            $enunciado = (string) ($desafio['enunciado'] ?? '');

            if ($imagem === '') {
                throw new RuntimeException("a rodada {$rodada} do TJPA veio sem imagem para classificar");
            }

            $maxCliques = isset($desafio['maxCliques']) && $desafio['maxCliques'] !== null
                ? (int) $desafio['maxCliques']
                : null;

            // 🔴 A FORMA é da rodada, não da origem: o mesmo sitekey serviu quatro enunciados
            // diferentes em oito giros (medido no TJPA em 03/11). Por isso a tarefa é escolhida
            // aqui, a cada volta, e não decidida na implantação — robô que fixa a forma quebra
            // sozinho um dia, sem ninguém ter mudado nada dos dois lados.
            $pontos = ($desafio['forma'] ?? 'canvas') === 'grade'
                ? $this->captcha()->classificarGrade(
                    $imagem,
                    $enunciado,
                    $desafio['referencia'] ?? null,
                    (int) ($desafio['linhas'] ?? 3),
                    (int) ($desafio['colunas'] ?? 3),
                )
                : $this->captcha()->resolverCoordenadas($imagem, $enunciado, $maxCliques);

            // "Workers could not solve" é rotina e NÃO é cobrada. Abortar aqui jogaria fora as
            // rodadas já pagas; pedir a próxima custa uma classificação, que é ordem de grandeza
            // menor do que recomeçar a sessão inteira — e o contêiner já gira o desafio de graça
            // antes de devolver a próxima.
            if ($pontos === null || $pontos === []) {
                Log::warning('tjpa: classificação sem resposta, seguindo para a próxima rodada', ['rodada' => $rodada]);

                continue;
            }

            $pagas++;
            $resposta = $this->rpa->tjpaCertidaoResponderDesafio($sessao, $pontos);
            $desfecho = (string) ($resposta['desfecho'] ?? '');

            if ($desfecho === 'TOKEN') {
                Log::info('tjpa: hCaptcha vencido na própria aba', ['rodadas' => $pagas]);

                return $pagas;
            }

            // 🔴 `TELA_PARADA` NÃO é rodada nova. Sem esta guarda, classificar a mesma imagem de
            // novo gastaria as seis rodadas sem nunca esperar o token — foi o modo de falha que o
            // laço equivalente da JUCER pagou para aprender.
            if ($desfecho === 'TELA_PARADA') {
                throw new RuntimeException("a rodada {$rodada} do TJPA parou sem trocar de imagem e sem token");
            }
        }

        throw new RuntimeException('o hCaptcha do TJPA pediu mais rodadas que o teto de '.self::MAXIMO_RODADAS);
    }

    private function captcha(): TwoCaptcha
    {
        return $this->captcha ??= app(TwoCaptcha::class);
    }
}
