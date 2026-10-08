<?php

namespace App\Services\Jucer;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Entra na JUCER (Empresa Fácil de RO) pelo Login Único do gov.br com o certificado A1.
 *
 * Contrato, hosts e as armadilhas medidas: `docs/provedores/jucer/junta-comercial-ro.md`.
 *
 * 🔴 **O desafio do hCaptcha é resolvido DENTRO da nossa aba, não comprado pronto.** Esta é a
 * diferença entre entrar e tomar `ERL0033800`. Um token de farm é bem formado e mesmo assim
 * recusado, porque carrega a sessão, o IP e o navegador de quem resolveu — medido em 2026-08-29
 * nos dois modos do 2Captcha, e o caminho do CPF falha igual (`ERL0000900`), o que prova que o
 * certificado nunca foi o problema. Aqui o serviço externo faz UMA coisa: olha nove ladrilhos e
 * diz quais clicar. Quem clica e quem recebe o token é o chromium do contêiner.
 *
 * O laço tem três passos e repete enquanto o gov.br pedir rodada:
 *
 * ```
 * abrir ──▶ desafio ──▶ classificarGrade (2Captcha) ──▶ responder ──┐
 *              ▲                                                    │
 *              └──────────────── outra rodada ──────────────────────┘
 *                                                     token ──▶ entrar
 * ```
 *
 * ⚠️ **Cada rodada custa ~US$ 0,006 (≈ R$ 0,033) do NOSSO bolso**, fora do ledger do cliente. As
 * medições viram 2 rodadas por login (≈ R$ 0,07). O teto existe para que uma tela que não avança
 * não vire torneira: acima dele o login falha, e falhar barato é o comportamento certo.
 */
class JucerLoginService
{
    /** Teto de rodadas. Gêmeo do `MAXIMO_RODADAS` do `desafio.js` — mudar exige mudar os dois. */
    public const MAXIMO_RODADAS = 6;

    public function __construct(
        private RpaClient $rpa,
        private TwoCaptcha $captcha,
    ) {}

    /**
     * Abre a sessão, vence o captcha e entra. Devolve a sessão VIVA no contêiner.
     *
     * A aba sobrevive de propósito: é ela que carrega a sessão do portal para pedir a certidão
     * depois. Quem chama é dono dela e responde pelo `jucerLoginDescartar`.
     *
     * @return array{ok: bool, sessao: string|null, url: string|null, rodadas: int, erro: string|null}
     */
    public function entrar(string $operacao = 'login-certificate', ?string $cpf = null): array
    {
        $abertura = $this->rpa->jucerLoginAbrir();

        if (($abertura['estado'] ?? '') !== 'SUCESSO') {
            return $this->erro('não abriu a tela do Login Único', $abertura);
        }

        $sessao = (string) ($abertura['sessao'] ?? '');

        if ($sessao === '') {
            return $this->erro('o contêiner não devolveu identificador de sessão', $abertura);
        }

        // Contador vivo: o `finally` do laço precisa dizer quanto custou mesmo quando ele falha —
        // "rodadas gastas: 0" num login que classificou duas telas é relatório mentiroso.
        $gastas = 0;

        try {
            $rodadas = $this->vencerCaptcha($sessao, $gastas, $operacao, $cpf);
        } catch (\RuntimeException $e) {
            $this->rpa->jucerLoginDescartar($sessao);

            return ['ok' => false, 'sessao' => null, 'url' => null, 'rodadas' => $gastas, 'erro' => $e->getMessage()];
        }

        $entrada = $this->rpa->jucerLoginEntrar($sessao);

        if (($entrada['estado'] ?? '') !== 'SUCESSO') {
            // A aba já não serve: o `authorization_id` foi queimado no envio.
            $this->rpa->jucerLoginDescartar($sessao);

            return $this->erro('o gov.br recusou o login', $entrada, $rodadas);
        }

        return [
            'ok' => true,
            'sessao' => $sessao,
            'url' => (string) ($entrada['url'] ?? ''),
            'rodadas' => $rodadas,
            'erro' => null,
        ];
    }

    /**
     * 🔬 Vence o captcha e manda o token pelo caminho do CPF, sem entrar com o certificado.
     *
     * Diagnóstico, não produto: responde se `ERL0033800` é token recusado ou certificado recusado.
     * Consome a sessão e custa as mesmas rodadas de classificação de um login normal.
     *
     * @return array{ok: bool, rodadas: int, erl: string|null, url: string|null, texto: string|null, erro: string|null}
     */
    public function sondarPeloCpf(string $cpf): array
    {
        $r = $this->entrar('enter-account-id', $cpf);

        return [
            'ok' => $r['ok'],
            'rodadas' => $r['rodadas'],
            'url' => $r['url'],
            'erro' => $r['erro'],
        ];
    }

    /**
     * Percorre as rodadas até o token nascer na aba. Devolve quantas rodadas custaram.
     *
     * @throws \RuntimeException quando o captcha não cede dentro do teto
     */
    private function vencerCaptcha(string $sessao, int &$gastas, string $operacao = 'login-certificate', ?string $cpf = null): int
    {
        for ($rodada = 1; $rodada <= self::MAXIMO_RODADAS * 2; $rodada++) {
            // O teto conta CLASSIFICAÇÕES pagas, não voltas do laço: recarga também custa, e um
            // laço que só recarrega gastaria sem limite se o teto olhasse a variável errada.
            if ($gastas >= self::MAXIMO_RODADAS) {
                break;
            }

            // O CPF (quando há) e a operação só importam na PRIMEIRA volta: é ela que clica o botão
            // real e faz a página disparar o hCaptcha. Depois disso o desafio já está aberto.
            $desafio = $this->rpa->jucerLoginDesafio($sessao, $operacao, $rodada === 1 ? $cpf : null);

            if (($desafio['estado'] ?? '') !== 'SUCESSO') {
                throw new \RuntimeException('o desafio não abriu: '.$this->resumir($desafio));
            }

            // Acontece: o hCaptcha às vezes libera sem mostrar nada. Tratar como erro jogaria fora
            // um login que já estava pronto — e é grátis.
            if ($desafio['pronto'] ?? false) {
                Log::info('jucer: hCaptcha liberou sem desafio visual', ['rodadas' => $gastas]);

                return $gastas;
            }

            $gastas++;

            $cliques = $this->captcha->classificarGrade(
                (string) ($desafio['grade'] ?? ''),
                (string) ($desafio['instrucao'] ?? ''),
                $desafio['referencia'] ?? null,
                (int) ($desafio['linhas'] ?? 3),
                (int) ($desafio['colunas'] ?? 3),
            );

            // 🔴 Classificação sem resposta NÃO derruba o login. `Workers could not solve the
            // Captcha` é rotina, e abortar aqui joga fora as rodadas já pagas MAIS o
            // `authorization_id` da tela, que não se recupera. Recarregar troca as imagens e custa
            // uma classificação — a conta é uma ordem de grandeza menor.
            if ($cliques === null) {
                Log::warning('jucer: classificação sem resposta; recarregando a rodada', ['rodada' => $rodada]);

                $recarga = $this->rpa->jucerLoginRecarregarDesafio($sessao);

                if (($recarga['estado'] ?? '') !== 'SUCESSO' || ! ($recarga['trocou'] ?? false)) {
                    throw new \RuntimeException("a rodada {$rodada} não foi classificada e o desafio não recarregou");
                }

                continue;
            }

            $resposta = $this->rpa->jucerLoginResponderDesafio($sessao, $cliques);

            if (($resposta['estado'] ?? '') !== 'SUCESSO') {
                throw new \RuntimeException("não consegui responder a rodada {$rodada}: ".$this->resumir($resposta));
            }

            if ($resposta['pronto'] ?? false) {
                Log::info('jucer: hCaptcha vencido na própria aba', ['rodadas' => $gastas]);

                return $gastas;
            }

            // 🔴 Tela parada NÃO é rodada nova. Sem esta guarda, classificar a mesma imagem de novo
            // é dinheiro queimado num laço que nunca sai do lugar. O `sumiu` distingue o caso em
            // que o widget fechou a grade e ficou verificando sem nunca devolver o token — que é
            // outro defeito, e merece outra frase.
            if (! ($resposta['trocou'] ?? false)) {
                throw new \RuntimeException(($resposta['sumiu'] ?? false)
                    ? "a rodada {$rodada} fechou a grade e o token nunca chegou"
                    : "a rodada {$rodada} não avançou nem devolveu token — recusa silenciosa");
            }
        }

        throw new \RuntimeException('o hCaptcha pediu mais rodadas que o teto de '.self::MAXIMO_RODADAS);
    }

    /** @param array<string, mixed> $resposta */
    private function resumir(array $resposta): string
    {
        return trim(($resposta['codigo'] ?? 'SEM_CODIGO').' — '.($resposta['mensagem'] ?? 'sem mensagem'));
    }

    /**
     * @param  array<string, mixed>  $resposta
     * @return array{ok: bool, sessao: null, url: null, rodadas: int, erro: string}
     */
    private function erro(string $contexto, array $resposta, int $rodadas = 0): array
    {
        return [
            'ok' => false,
            'sessao' => null,
            'url' => null,
            'rodadas' => $rodadas,
            'erro' => $contexto.': '.$this->resumir($resposta),
        ];
    }
}
