<?php

namespace App\Services\Tjpa;

use App\Services\Captcha\DesafioNaAba;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Dto\TjpaCertidaoConsultaV1;
use App\Services\Rpa\RpaClient;
use App\Support\Uf;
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
    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ?TwoCaptcha $captcha = null,
        private ?DesafioNaAba $laco = null,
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
        ?string $estadoCivil = null,
        ?string $nacionalidade = null,
        ?string $ufNascimento = null,
    ): array {
        $pf = strtoupper($tipoPessoa) === 'CPF';
        if ($pf) {
            if (blank($estadoCivil)) {
                throw new RuntimeException('O TJPA exige estado civil para emitir certidão de pessoa física.');
            }
            if (! TjpaCertidaoConsultaV1::brasileira($nacionalidade) || ! Uf::valida($ufNascimento)) {
                throw new RuntimeException('A consulta do TJPA exige nacionalidade brasileira e UF de nascimento válida.');
            }
        }

        $abertura = $this->rpa->tjpaCertidaoAbrir($documento, $tipoPessoa, $nascimento, exigirEmissao: true);
        $sessao = (string) ($abertura['sessao'] ?? '');

        if ($sessao === '') {
            throw new RuntimeException('o contêiner não devolveu sessão do TJPA');
        }

        $rodadas = 0;

        try {
            $rodadas = $this->laco()->vencer(
                fn () => $this->rpa->tjpaCertidaoDesafio($sessao),
                fn (array $r) => $this->rpa->tjpaCertidaoResponderDesafio($sessao, $r),
                'tjpa',
            );

            $pesquisa = $this->rpa->tjpaCertidaoPesquisar($sessao);
            if (($pesquisa['estado'] ?? null) !== 'SUCESSO') {
                return $pesquisa;
            }

            $saida = $this->rpa->tjpaCertidaoEmitir(
                $sessao, $razaoSocial, $natureza, $tipoCertidao, $campos,
                estadoCivil: $estadoCivil,
                naturalidade: $pf ? Uf::nome($ufNascimento) : null,
                nacionalidade: $pf ? 'BRASIL' : null,
            );
            $saida['rodadas_captcha'] = $rodadas;

            Log::info('tjpa: resultado da emissão', [
                'tipo_pessoa' => $tipoPessoa,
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

    private function laco(): DesafioNaAba
    {
        return $this->laco ??= new DesafioNaAba($this->captcha);
    }
}
