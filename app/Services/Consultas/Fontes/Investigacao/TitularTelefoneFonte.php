<?php

namespace App\Services\Consultas\Fontes\Investigacao;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteComprovanteLocalizavel;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSkynetBase;
use App\Support\Telegram\ComandoSkynet;

/**
 * De quem é um TELEFONE, e onde essa pessoa mora (`/telefone`).
 *
 * 🔴 **É a única das quatro buscas da ponte que devolve ENDEREÇO.** Numa execução a pergunta que
 * fica sem resposta não é "quem é", é "onde citar, onde penhorar, onde oficiar". O telefone chega
 * de fora do sistema — contrato, petição da outra parte, anúncio, boletim — e é a ponta solta mais
 * comum de um processo: dá para ligar, mas não para endereçar. Esta fonte fecha isso.
 *
 * 🔴 **A entrada NÃO é o documento do alvo.** O alvo do lote continua sendo o CPF/CNPJ investigado
 * (é quem paga e onde o resultado pendura); o número viaja como campo extra `telefone`, no mesmo
 * desenho da placa da `ConfirmacaoVeicularFonte`. Por isso `aplicavelPara()` e `params()` são
 * sobrescritos — herdados, a fonte perguntaria pelo CPF do alvo.
 *
 * ⚠️ **Busca reversa é indício, não identificação.** A base liga número a cadastro por caminhos que
 * não declara: linha portada, número reaproveitado, cadastro antigo, formulário preenchido por um
 * parente. O resultado responde "o titular consta como sendo esta pessoa" — que é exatamente a
 * pergunta útil quando se quer saber se o telefone da petição é do réu ou de um terceiro.
 *
 * 🔴 **`FonteNaoIdempotente`, como toda fonte da ponte.** A origem é uma conta de USUÁRIO no
 * Telegram e a mensagem é at-most-once: silêncio pode ter consumido a consulta do plano do outro
 * lado e perdido só a resposta. Retry automático manda a mesma pergunta duas vezes — o padrão de
 * spam que custa a CONTA, não a mensagem.
 *
 * Contrato medido e fixture: `tests/Fixtures/Skynet/telefone.txt` (2026-08-27).
 * Desenho: docs/plataforma/telegram.md.
 */
class TitularTelefoneFonte extends FonteSkynetBase implements FonteComprovanteFicha, FonteComprovanteLocalizavel, FonteNaoIdempotente, FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'titular_telefone';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return '/telefone';
    }

    protected function comando(): string
    {
        return 'telefone';
    }

    /**
     * Telefone não tem tipo de pessoa, e a linha empresarial é justamente o caso interessante:
     * o número que atende pela empresa investigada pode estar no CPF de um sócio.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * 🔴 Recusar aqui é de graça. O bot não devolve erro para número malformado: devolve "não
     * encontrado" DEPOIS de consumir a consulta do plano — e ele espera DDD + número tudo junto,
     * então `(11) 99999-9999` queimaria a consulta por causa dos parênteses.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->numero($alvo) !== null;
    }

    /** Mesma correção do `/email`: a pergunta é o NÚMERO, não o documento do alvo. */
    protected function mensagemNaoEncontrado(): string
    {
        return 'A base não liga nenhum cadastro a este telefone.';
    }

    public function params(array $alvo): array
    {
        return ['argumento' => (string) $this->numero($alvo)];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta busca parte de um telefone, não do documento do alvo. '
            .ComandoSkynet::Telefone->exigencia();
    }

    public function motivoSemReteste(): string
    {
        return 'A origem desta busca responde por mensagem, e uma tentativa sem resposta pode ter '
            .'sido entregue mesmo assim — repetir sozinho mandaria a mesma pergunta duas vezes. '
            .'O valor foi devolvido integralmente ao seu saldo; refazer a busca é um clique seu.';
    }

    /**
     * O número canônico (só dígitos, sem o `+55`), ou `null` quando não é telefone.
     *
     * Aceita `identificador` além de `telefone` porque o clique nasce num contato já projetado na
     * ficha investigativa de `/cpf3` (`TELEFONES PROPRIETÁRIO`, `COMERCIAIS`, `REFERENCIAIS`) — a
     * tela não precisa renomear campo para chamar esta fonte.
     */
    private function numero(array $alvo): ?string
    {
        $bruto = trim((string) ($alvo['telefone'] ?? $alvo['identificador'] ?? ''));

        return $bruto === '' ? null : ComandoSkynet::Telefone->normalizar($bruto);
    }

    /**
     * 🔴 **O endereço sai inteiro, e é ele o produto.** Quem pagou esta consulta pagou para saber
     * onde a pessoa está — devolver só o nome entregaria a metade que já se podia adivinhar. O
     * controle é anterior: a fonte é sensível (`advocacia.fontes_sensiveis`), tem gate próprio e
     * exige finalidade declarada e registrada na trilha.
     */
    protected function mapearSucesso(array $e): array
    {
        $nome = $e['nome'] ?? null;

        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 1,

            'telefone' => $e['telefone'] ?? null,
            'titular_nome' => $nome,
            'titular_documento' => $e['documento'] ?? null,

            'logradouro' => $e['logradouro'] ?? null,
            'numero' => $e['numero'] ?? null,
            'complemento' => $e['complemento'] ?? null,
            'bairro' => $e['bairro'] ?? null,
            'municipio' => $e['municipio'] ?? null,
            'uf' => $e['uf'] ?? null,
            'cep' => $e['cep'] ?? null,
            'endereco' => $this->endereco($e),

            'mensagem' => $this->mensagem($nome),
        ];
    }

    /**
     * O endereço numa linha só, para o card e para o dossiê.
     *
     * Montado aqui, e não em cada tela, pelo mesmo motivo do dicionário de termos do veículo: três
     * telas montando a mesma linha divergem na primeira vez que uma delas ganha o complemento.
     * Peça ausente some — `SEM INFORMAÇÃO` já virou `null` no parser, e vírgula solta em endereço
     * de petição é o tipo de detalhe que faz o documento parecer gerado por máquina.
     */
    private function endereco(array $e): ?string
    {
        $rua = implode(', ', array_filter([
            $e['logradouro'] ?? null,
            $e['numero'] ?? null,
            $e['complemento'] ?? null,
        ]));

        $cidade = implode('/', array_filter([$e['municipio'] ?? null, $e['uf'] ?? null]));

        $partes = array_filter([$rua, $e['bairro'] ?? null, $cidade, $e['cep'] ?? null]);

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /**
     * A origem devolve UM registro, não uma relação — não há tabela a imprimir.
     *
     * O contrato exige o método; devolver vazio é a resposta honesta e faz a blade pular a seção.
     * O corpo do comprovante é a ficha abaixo.
     */
    public function colunasComprovante(): array
    {
        return [];
    }

    /**
     * 🔴 **A ordem dos campos é a ordem da decisão, não a da resposta do bot.**
     *
     * Quem compra esta consulta está a caminho de citar alguém. Então o documento abre com quem é e
     * ONDE — o endereço inteiro numa linha, pronto para copiar para a petição — e só depois abre o
     * endereço em partes, que é o que o dossiê e o ofício usam. O telefone consultado vem por
     * último entre os identificadores: ele é o que o leitor JÁ tinha.
     *
     * ⚠️ A ressalva do vínculo fica colada no titular, não num rodapé. "Este telefone é do fulano"
     * é a frase que o leitor leva embora, e ela precisa carregar junto o que a origem não garante.
     */
    public function fichasComprovante(array $bloco): array
    {
        return [[
            'titulo' => 'Titular do telefone',
            'itens' => [
                [
                    'rotulo' => 'Titular',
                    'valor' => (string) ($bloco['titular_nome'] ?? ''),
                    'nota' => 'A base não informa desde quando a linha é do titular: número portado, '
                        .'reaproveitado ou cadastro antigo produzem o mesmo registro.',
                ],
                ['rotulo' => 'CPF/CNPJ do titular', 'valor' => (string) ($bloco['titular_documento'] ?? ''), 'mono' => true],
                [
                    'rotulo' => 'Endereço',
                    'valor' => (string) ($bloco['endereco'] ?? ''),
                    'nota' => 'Endereço do cadastro associado à linha, não de registro público. '
                        .'Localiza e orienta a diligência; não dispensa a citação regular.',
                ],
                ['rotulo' => 'Logradouro', 'valor' => (string) ($bloco['logradouro'] ?? '')],
                ['rotulo' => 'Número', 'valor' => (string) ($bloco['numero'] ?? '')],
                ['rotulo' => 'Complemento', 'valor' => (string) ($bloco['complemento'] ?? '')],
                ['rotulo' => 'Bairro', 'valor' => (string) ($bloco['bairro'] ?? '')],
                ['rotulo' => 'Município', 'valor' => trim(implode('/', array_filter([
                    $bloco['municipio'] ?? null, $bloco['uf'] ?? null,
                ])), '/')],
                ['rotulo' => 'CEP', 'valor' => (string) ($bloco['cep'] ?? ''), 'mono' => true],
                ['rotulo' => 'Telefone consultado', 'valor' => (string) ($bloco['telefone'] ?? ''), 'mono' => true],
            ],
        ]];
    }

    /** Um endereço só — é o que a origem devolve, e é o que a diligência precisa conferir. */
    public function enderecosComprovante(array $bloco): array
    {
        $partes = array_filter([
            'logradouro' => $bloco['logradouro'] ?? null,
            'numero' => $bloco['numero'] ?? null,
            'bairro' => $bloco['bairro'] ?? null,
            'municipio' => $bloco['municipio'] ?? null,
            'uf' => $bloco['uf'] ?? null,
            'cep' => $bloco['cep'] ?? null,
        ], fn ($v) => trim((string) $v) !== '');

        // Sem logradouro E sem CEP não há o que geocodificar com precisão: a coordenada cairia no
        // centro do município e a foto seria de uma rua qualquer — pior que não ter foto, porque
        // parece diligência feita.
        $enderecavel = isset($partes['logradouro']) || isset($partes['cep']);

        return $enderecavel ? [$partes] : [];
    }

    private function mensagem(?string $nome): string
    {
        if ($nome === null) {
            return 'O número foi localizado na base, mas a origem não informou o titular.';
        }

        return "O telefone consta em nome de {$nome}. A base não declara desde quando nem como o "
            .'número foi vinculado — linha portada, número reaproveitado e cadastro antigo produzem '
            .'o mesmo registro, então trate como indício a conferir.';
    }
}
