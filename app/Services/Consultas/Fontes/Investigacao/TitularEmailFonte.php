<?php

namespace App\Services\Consultas\Fontes\Investigacao;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSkynetBase;
use App\Support\Cpf;
use App\Support\Telegram\ComandoSkynet;

/**
 * Quem está cadastrado sob um E-MAIL (`/email`).
 *
 * A ponta solta mais comum depois do telefone: o endereço aparece numa procuração, num contrato,
 * num anúncio ou no cabeçalho de uma petição, e não leva a documento nenhum. A busca devolve as
 * pessoas que a base liga àquele endereço, com CPF, nascimento e sexo.
 *
 * ⚠️ **É o indício MAIS FRACO dos quatro comandos da ponte, e isso não é opinião — foi medido.** No
 * smoke de 2026-08-27, um endereço pessoal conhecido devolveu uma pessoa que não é a titular dele; o
 * segundo endereço devolveu duas. A base liga e-mail a cadastro por caminhos que não declara:
 * formulário preenchido por terceiro, endereço reaproveitado, dado velho, e-mail de um familiar.
 * Por isso a fonte devolve LISTA mesmo quando vem um só, e o card diz que o vínculo é a conferir —
 * apresentar o primeiro nome como "o titular" seria afirmar o que a origem não afirma.
 *
 * 🔴 **A entrada NÃO é o documento do alvo.** O alvo do lote continua sendo o CPF/CNPJ investigado;
 * o endereço viaja como campo extra `email`, no desenho da placa da `ConfirmacaoVeicularFonte`.
 * `aplicavelPara()` e `params()` são sobrescritos — herdados, a fonte perguntaria pelo CPF do alvo.
 *
 * 🔴 **`FonteNaoIdempotente`, como toda fonte da ponte.** A origem é uma conta de USUÁRIO no
 * Telegram e a mensagem é at-most-once: silêncio pode ter consumido a consulta do plano do outro
 * lado. Retry automático manda a mesma pergunta duas vezes — o padrão de spam que custa a CONTA.
 *
 * Contrato medido e fixture: `tests/Fixtures/Skynet/email.txt` (2026-08-27, caminho de 2
 * resultados). Desenho: docs/plataforma/telegram.md.
 */
class TitularEmailFonte extends FonteSkynetBase implements FonteComprovanteFicha, FonteNaoIdempotente, FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'titular_email';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return '/email';
    }

    protected function comando(): string
    {
        return 'email';
    }

    /** E-mail não tem tipo de pessoa: o endereço de contato da empresa investigada é o caso óbvio. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * 🔴 Recusar aqui é de graça. Endereço malformado não devolve erro no bot: devolve "não
     * encontrado" DEPOIS de consumir a consulta do plano.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->email($alvo) !== null;
    }

    /**
     * A pergunta desta fonte é o ENDEREÇO, não o documento do alvo — e o texto herdado da base
     * ("ficha para este documento") aparecia na tela dizendo respeito a outra coisa. Apareceu na
     * primeira vez que o ramo negativo chegou até o cliente, em 2026-09-03.
     */
    protected function mensagemNaoEncontrado(): string
    {
        return 'A base não liga nenhum cadastro a este e-mail.';
    }

    public function params(array $alvo): array
    {
        return ['argumento' => (string) $this->email($alvo)];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta busca parte de um e-mail, não do documento do alvo. '
            .ComandoSkynet::Email->exigencia();
    }

    public function motivoSemReteste(): string
    {
        return 'A origem desta busca responde por mensagem, e uma tentativa sem resposta pode ter '
            .'sido entregue mesmo assim — repetir sozinho mandaria a mesma pergunta duas vezes. '
            .'O valor foi devolvido integralmente ao seu saldo; refazer a busca é um clique seu.';
    }

    /**
     * O endereço em caixa baixa, ou `null` quando não é e-mail.
     *
     * Aceita `identificador` além de `email` porque o clique nasce num contato já projetado na
     * ficha investigativa de `/cpf3` (seção `E-MAILS`) — a tela não renomeia campo para chamar
     * esta fonte.
     */
    private function email(array $alvo): ?string
    {
        $bruto = trim((string) ($alvo['email'] ?? $alvo['identificador'] ?? ''));

        return $bruto === '' ? null : ComandoSkynet::Email->normalizar($bruto);
    }

    /**
     * ⚠️ **Devolve LISTA mesmo com um resultado só, e isso é deliberado.** A tentação seria promover
     * o candidato único a "titular do e-mail", como a `ConfirmacaoVeicularFonte` faz com o
     * proprietário. A diferença é a natureza da origem: lá o registro é do Detran e nomeia UM dono;
     * aqui é uma associação sem método declarado, e o smoke provou que um resultado único pode ser
     * a pessoa errada. Um nome sozinho num campo chamado "titular" é lido como fato — a mesma
     * lista, com dois, é lida como o que é.
     */
    protected function mapearSucesso(array $e): array
    {
        $candidatos = [];

        foreach ((array) ($e['candidatos'] ?? []) as $candidato) {
            $documento = preg_replace('/\D/', '', (string) ($candidato['cpf'] ?? '')) ?? '';

            // A origem manda PF e PJ na mesma chave (`CPF/CNPJ`). CPF com dígito inválido é ruído
            // de parse — oferecê-lo faria o usuário gastar a fonte seguinte num documento que não
            // existe. CNPJ passa pelo tamanho: quem valida o dígito dele é a fonte que o consumir.
            if (! (strlen($documento) === 14 || Cpf::valido($documento))) {
                continue;
            }

            $candidatos[$documento] = [
                'documento' => $documento,
                'nome' => $candidato['nome'] ?? null,
                'nascimento' => $candidato['nascimento'] ?? null,
                'sexo' => $candidato['sexo'] ?? null,
            ];
        }

        $candidatos = array_values($candidatos);
        $total = max((int) ($e['total'] ?? 0), count($candidatos));

        return [
            // Zero candidatos aqui é o caso estreito em que a origem devolveu blocos e nenhum
            // documento sobreviveu à validação. Para quem lê, o desfecho é o mesmo do
            // `nao_encontrado` da base — e o veredito tem de ser o mesmo, senão o chip de contagem
            // pinta "0 encontrados" em verde de achado.
            'status' => $candidatos === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $candidatos === [],
            'total_registros' => count($candidatos),
            'total_origem' => $total,
            'candidatos' => $candidatos,
            'mensagem' => $this->mensagem(count($candidatos), $total),
        ];
    }

    /** Mesma razão da irmã por nome: a relação sai como lista da ficha, no formato do card. */
    public function colunasComprovante(): array
    {
        return [];
    }

    /**
     * 🔴 **Este é o único comprovante do catálogo cujo valor é DEFENSIVO.**
     *
     * As outras peças existem para o advogado agir sobre o que elas dizem. Esta existe para
     * registrar que a busca foi feita e que o resultado **não sustenta ação** — o smoke de
     * 2026-08-27 devolveu, para um e-mail pessoal conhecido, uma pessoa que não é a titular dele.
     * Um documento bonito aqui seria um desserviço: ele convenceria.
     *
     * Por isso a ressalva é o primeiro item da ficha, e não uma nota de rodapé, e por isso a lista
     * se chama "cadastros associados" e não "titular". O comprovante prova que se procurou; nunca
     * que se encontrou alguém.
     */
    public function fichasComprovante(array $bloco): array
    {
        $candidatos = (array) ($bloco['candidatos'] ?? []);
        $total = (int) ($bloco['total_origem'] ?? count($candidatos));

        return [[
            'titulo' => 'Cadastros associados ao e-mail',
            'meta' => 'indício fraco — não identifica',
            'itens' => [
                [
                    'rotulo' => 'Natureza do resultado',
                    'valor' => 'Associação, não titularidade',
                    'nota' => 'A origem não declara COMO ligou o endereço a cada cadastro. Endereço '
                        .'compartilhado, formulário preenchido por terceiro e dado antigo produzem o '
                        .'mesmo registro. Nenhum dos nomes abaixo é apontado como titular do e-mail.',
                ],
                ['rotulo' => 'Cadastros encontrados', 'valor' => $candidatos === [] ? '' : (string) count($candidatos)],
                ['rotulo' => 'Resultados na origem', 'valor' => $total > count($candidatos) ? (string) $total : ''],
            ],
            'listas' => [[
                'titulo' => 'Pessoas que a base liga a este endereço',
                'linhas' => array_values(array_filter(array_map(
                    fn (array $c) => trim(implode(' · ', array_filter([
                        $c['nome'] ?? null,
                        $c['documento'] ?? null,
                        $c['nascimento'] ?? null,
                        $c['sexo'] ?? null,
                    ]))),
                    $candidatos,
                ))),
            ]],
        ]];
    }

    private function mensagem(int $exibidos, int $total): string
    {
        if ($exibidos === 0) {
            return 'A busca foi feita e a origem não devolveu nenhum cadastro utilizável para este e-mail.';
        }

        $frase = $exibidos === 1
            ? 'Um cadastro está associado a este e-mail.'
            : "{$exibidos} cadastros estão associados a este e-mail.";

        if ($total > $exibidos) {
            $frase .= " A origem informou {$total} no total e devolveu apenas os primeiros.";
        }

        return $frase.' A base não declara COMO o endereço foi vinculado — formulário preenchido por '
            .'terceiro, e-mail reaproveitado e cadastro antigo produzem o mesmo registro. Trate como '
            .'pista a conferir, nunca como identificação.';
    }
}
