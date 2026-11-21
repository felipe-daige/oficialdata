<?php

namespace App\Services\Consultas\Fontes\Investigacao;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSkynetBase;
use App\Support\Cpf;
use App\Support\Telegram\ComandoSkynet;

/**
 * O CPF de alguém a partir do NOME COMPLETO (`/nome`).
 *
 * É a pergunta inversa de toda a vitrine: em vez de partir de um documento, ela o PRODUZ. Serve o
 * caso que o advogado vive antes de conseguir consultar qualquer coisa — tem o nome da parte, do
 * sócio oculto ou do adquirente que aparece numa escritura, e nenhum documento para começar.
 *
 * 🔴 **Convive de propósito com `App\Services\Investigacao\BuscarCpfPorNome`, e as duas não são a
 * mesma coisa.** Aquele é o caminho do nó MASCARADO do canvas: a Receita publicou seis dígitos, o
 * serviço filtra os candidatos por eles, confirma sozinho quando sobra um só e grava a identidade
 * em `identidades_declaradas`. Esta é a venda avulsa da MESMA chamada, sem máscara nenhuma para
 * desempatar — ela devolve os homônimos e quem escolhe é o usuário. Mesmo preço (R$ 1,00) nos dois
 * caminhos, para que a superfície não vire arbitragem. É o mesmo par que a `InvestigativaCpfFonte`
 * faz com `DescobrirIdentidadePorCpf`.
 *
 * 🔴 **A entrada NÃO é o documento do alvo.** O alvo do lote continua sendo o CPF/CNPJ investigado
 * — é quem paga, onde o resultado pendura e o que o presenter e o estorno endereçam. O nome
 * pesquisado viaja como campo extra (`nome_busca`), do mesmo jeito que a placa da
 * `ConfirmacaoVeicularFonte`. Por isso `aplicavelPara()` e `params()` são sobrescritos: herdados,
 * a fonte perguntaria pelo CPF do alvo — que é justamente o que ela existe para descobrir.
 *
 * ⚠️ `nome_busca`, não `nome`: `nome` já existe em `advocacia.requisitos_pf` como o nome do TITULAR
 * do CPF (identidade que certidões exigem). Reusar a chave faria o nome do alvo virar termo de
 * busca sozinho, e o campo mudaria de significado conforme a fonte marcada.
 *
 * 🔴 **`FonteNaoIdempotente`, como toda fonte da ponte.** A origem é uma conta de USUÁRIO no
 * Telegram e a mensagem é at-most-once: um silêncio pode ter consumido a consulta do plano do outro
 * lado e perdido só a resposta. Retry automático mandaria a mesma pergunta duas vezes — é o padrão
 * de spam que custa a CONTA, não a mensagem.
 *
 * Contrato medido e fixture: `tests/Fixtures/Skynet/nome.txt`. Desenho: docs/plataforma/telegram.md.
 */
class BuscaCpfPorNomeFonte extends FonteSkynetBase implements FonteComprovanteFicha, FonteNaoIdempotente, FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'busca_cpf_por_nome';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return '/nome';
    }

    protected function comando(): string
    {
        return 'nome';
    }

    /**
     * Nome não tem tipo de pessoa. Quem investiga um CNPJ e quer o CPF do sócio que assinou o
     * contrato faz a mesma pergunta de quem investiga uma pessoa — barrar PJ aqui esconderia a
     * fonte justamente do caso em que ela abre o quadro.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Sem nome completo não sai do lugar.
     *
     * 🔴 Recusar aqui é de graça. O bot não devolve erro para argumento malformado: devolve "não
     * encontrado" DEPOIS de consumir a consulta do plano — e nome de uma palavra só devolveria o
     * país inteiro, que é a mesma consulta queimada por outro motivo.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->nome($alvo) !== null;
    }

    public function params(array $alvo): array
    {
        return ['argumento' => (string) $this->nome($alvo)];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta busca parte de um nome, não do documento do alvo. '
            .ComandoSkynet::Nome->exigencia();
    }

    public function motivoSemReteste(): string
    {
        return 'A origem desta busca responde por mensagem, e uma tentativa sem resposta pode ter '
            .'sido entregue mesmo assim — repetir sozinho mandaria a mesma pergunta duas vezes. '
            .'O valor foi devolvido integralmente ao seu saldo; refazer a busca é um clique seu.';
    }

    protected function mensagemNaoEncontrado(): string
    {
        return 'A busca foi concluída, mas nenhum CPF foi encontrado para o nome informado.';
    }

    /**
     * O nome canônico a pesquisar, ou `null` quando não veio ou não é nome completo.
     *
     * Aceita `identificador` além de `nome_busca` pelo mesmo motivo da placa: o clique nasce num nó
     * do canvas cujo identificador É o nome (sócio mascarado, parte sem documento), e a tela não
     * precisa renomear campo para chamar esta fonte.
     */
    private function nome(array $alvo): ?string
    {
        $bruto = trim((string) ($alvo['nome_busca'] ?? $alvo['identificador'] ?? ''));

        return $bruto === '' ? null : ComandoSkynet::Nome->normalizar($bruto);
    }

    /**
     * 🔴 **O CPF sai INTEIRO, e é ele o produto.** Mascarar o documento ao lado do nome completo,
     * do nascimento e do sexo — que também vão por extenso — protegeria a aparência e mais nada:
     * quem pagou esta consulta pagou exatamente para saber qual é o CPF. O controle real está
     * antes: a fonte é sensível (`advocacia.fontes_sensiveis`) e exige finalidade declarada e
     * registrada na trilha.
     *
     * ⚠️ **`total_origem` e o número de candidatos são coisas diferentes, e a diferença importa.**
     * O bot diz quantos achou e imprime só uma parte. Somar os dois num número só faria a tela
     * afirmar "3 encontrados" sobre uma busca que achou 40 — e o usuário concluiria que o homônimo
     * que procura não existe, quando ele só não coube na resposta.
     */
    protected function mapearSucesso(array $e): array
    {
        $candidatos = [];

        foreach ((array) ($e['candidatos'] ?? []) as $candidato) {
            $cpf = preg_replace('/\D/', '', (string) ($candidato['cpf'] ?? '')) ?? '';

            // CPF inválido não é candidato: é ruído de parse ou dígito trocado na origem, e
            // oferecê-lo faria o usuário gastar a fonte seguinte num documento que não existe.
            if (! Cpf::valido($cpf)) {
                continue;
            }

            $candidatos[$cpf] = [
                'cpf' => $cpf,
                'cpf_formatado' => Cpf::formatar($cpf),
                'nome' => $candidato['nome'] ?? null,
                'nascimento' => $candidato['nascimento'] ?? null,
                'sexo' => $candidato['sexo'] ?? null,
            ];
        }

        $candidatos = array_values($candidatos);
        $total = max((int) ($e['total'] ?? 0), count($candidatos));

        // ⚠️ Zero candidatos AQUI não é o mesmo "nada consta" do `nao_encontrado` da base — este é o
        // caso estreito em que a origem devolveu blocos e nenhum CPF sobreviveu à validação de
        // dígito. O desfecho para quem lê é idêntico (a busca rodou e não entregou documento
        // utilizável), então o veredito tem de ser o mesmo: deixar `nada_consta` em `false` com
        // zero achados faria o chip contar "0 CPFs encontrados" em verde de achado.
        return [
            'status' => $candidatos === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $candidatos === [],
            'total_registros' => count($candidatos),
            'total_origem' => $total,
            'candidatos' => $candidatos,
            'mensagem' => $this->mensagem(count($candidatos), $total),
        ];
    }

    /**
     * A relação de candidatos sai como LISTA na ficha, não pela tabela genérica.
     *
     * O job tabela `bloco['registros']`, e esta fonte guarda `candidatos` — alias-lo no jsonb só
     * para alimentar a tabela duplicaria o dado na linha do resultado, que é lida em toda listagem.
     * A lista da ficha imprime a mesma coisa e no MESMO formato do card (`blocoBuscaCpfPorNome`),
     * que é o que evita a tela e o papel divergirem.
     */
    public function colunasComprovante(): array
    {
        return [];
    }

    /**
     * 🔴 **O que esta peça vale não é o dado: é o REGISTRO DA DECISÃO.**
     *
     * Homônimo é o caso normal desta busca. O advogado escolhe um CPF entre onze e age sobre ele —
     * e a pergunta que aparece meses depois, quando a escolha é contestada, é "por que este?". A
     * resposta defensável é "porque a data de nascimento e o sexo batiam, e estes eram todos os
     * candidatos que a origem devolveu naquela data".
     *
     * Por isso o comprovante imprime **todos os candidatos, inclusive os descartados**, e não só o
     * escolhido. Um documento que guardasse apenas o CPF usado destruiria exatamente a informação
     * que justifica tê-lo usado — e faria a peça parecer uma afirmação da plataforma sobre quem é
     * a pessoa, que é o que ela não é.
     */
    public function fichasComprovante(array $bloco): array
    {
        $candidatos = (array) ($bloco['candidatos'] ?? []);
        $total = (int) ($bloco['total_origem'] ?? count($candidatos));

        return [[
            'titulo' => 'Pessoas com o nome pesquisado',
            'meta' => 'nome igual não é a mesma pessoa',
            'itens' => [
                ['rotulo' => 'CPFs correspondentes', 'valor' => $candidatos === [] ? '' : (string) count($candidatos)],
                [
                    'rotulo' => 'Resultados na origem',
                    'valor' => $total > count($candidatos) ? (string) $total : '',
                    'nota' => 'A origem informou mais resultados do que devolveu. A busca não tem '
                        .'paginação: um nome mais específico reduz a lista.',
                ],
            ],
            'listas' => [[
                // Nascimento e sexo na MESMA linha do CPF: são eles que sustentam a escolha, e
                // separá-los em outra seção obrigaria o leitor a cruzar duas listas para desempatar.
                'titulo' => 'Candidatos devolvidos pela origem (todos, inclusive os descartados)',
                'linhas' => array_values(array_filter(array_map(
                    fn (array $c) => trim(implode(' · ', array_filter([
                        // Rotulado: o comprovante lê "Rótulo: valor" e monta a tabela (13/11/2026).
                        filled($c['nome'] ?? null) ? 'Nome: '.$c['nome'] : null,
                        filled($c['cpf_formatado'] ?? null) ? 'CPF: '.$c['cpf_formatado'] : null,
                        filled($c['nascimento'] ?? null) ? 'Nascimento: '.$c['nascimento'] : null,
                        filled($c['sexo'] ?? null) ? 'Sexo: '.$c['sexo'] : null,
                    ]))),
                    $candidatos,
                ))),
            ]],
        ]];
    }

    /** A frase do card: diz quantos vieram e avisa quando a origem achou mais do que imprimiu. */
    private function mensagem(int $exibidos, int $total): string
    {
        if ($exibidos === 0) {
            return 'A busca foi feita e a origem não devolveu nenhum CPF utilizável para este nome.';
        }

        $frase = $exibidos === 1
            ? 'Um CPF corresponde ao nome pesquisado.'
            : "{$exibidos} CPFs correspondem ao nome pesquisado.";

        if ($total > $exibidos) {
            $frase .= " A origem informou {$total} resultados no total e devolveu apenas os "
                .'primeiros — nome mais específico reduz a lista.';
        }

        return $frase.' Homônimo é comum: confira nascimento e sexo antes de seguir com um deles.';
    }
}
