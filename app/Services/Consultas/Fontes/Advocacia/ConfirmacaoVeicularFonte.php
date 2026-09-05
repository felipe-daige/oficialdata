<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteSkynetBase;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Veiculo;

/**
 * Quem é o dono do veículo HOJE, a partir da PLACA (`/placa`).
 *
 * 🔴 **Existe porque a descoberta por CPF não responde a pergunta que o produto promete.** A
 * `HistoricoVeicularFonte` (Direct Data, R$ 1,80, entrada por CPF) devolve um retrato ANUAL sem
 * `dataAquisicao` e sem status: o carro vendido em 2019 chega na mesma relação do que o alvo dirige
 * hoje. Medido em 2026-08-27 num alvo real: **os três veículos que a base ligou ao CPF estavam, os
 * três, em nome de terceiros na consulta por placa.** Vender aquela relação como patrimônio seria
 * vender uma lista de placas velhas — por isso todo bem que sai de lá nasce
 * `VINCULO_INDETERMINADO` + `CONFIANCA_INDICIO`, e por isso esta fonte é o passo que fecha o par.
 *
 * A cadeia é: `historico_veicular` descobre a PLACA (por CPF) → esta fonte diz de quem ela é agora
 * (por placa) → `ConsultaVeicularFipe` daria o valor de mercado. Cada seta é um clique com preço à
 * vista, nunca um kit: o custo é POR PLACA e o alvo pode ter 1 ou 9 carros.
 *
 * ⚠️ **`emissao_ultimo_crv` é TETO da posse atual, não data de venda.** O CRV é reemitido a cada
 * transferência — mas também em segunda via, mudança de característica e mudança de município. Ele
 * autoriza dizer "o dono de hoje tem o carro desde no máximo esta data", e nada além. É o que mais
 * perto chega de datar a saída do bem do patrimônio do alvo, e em fraude à execução (art. 792 CPC)
 * é a data que se compara com a da citação — como INDÍCIO datado, não como prova. Prova é o
 * prontuário do Detran.
 *
 * 🔴 **A origem é um BOT de terceiro, e isso limita o veredito por construção.** Não há comprovante
 * com fé pública, não há contrato de campos e o formato pode mudar sem aviso. O que ela tem e a
 * Direct Data não tem é FRESCOR: a resposta medida trouxe `ULTIMA ATUALIZAÇÃO` do dia anterior,
 * contra a base anual do histórico. Frescor é exatamente o que esta pergunta precisa.
 *
 * 🔴 **`FonteNaoIdempotente`, pela mesma razão da `InvestigativaCpfFonte`.** A ponte é uma conta de
 * USUÁRIO no Telegram e a mensagem é at-most-once: um silêncio pode ter consumido a consulta do
 * plano do outro lado e perdido só a resposta. Sem este contrato o motor reenviaria `/placa`
 * sozinho — mensagem duplicada é o padrão de spam que custa a CONTA, não a mensagem.
 *
 * Contrato medido e fixture: `tests/Fixtures/Skynet/placa.txt`. Desenho: docs/plataforma/telegram.md.
 */
class ConfirmacaoVeicularFonte extends FonteSkynetBase implements FonteComprovanteFicha, FonteNaoIdempotente, FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'confirmacao_veicular';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return '/placa';
    }

    protected function comando(): string
    {
        return 'placa';
    }

    /**
     * A placa não tem tipo de pessoa: o dono pode ser PF ou PJ, e é justamente o caso em que o
     * carro do alvo aparece no CNPJ da empresa dele que interessa em execução.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * 🔴 Esta fonte NÃO parte do documento do alvo — parte da PLACA, que vem do bem já descoberto.
     * É o mesmo desenho da `PesquisaPreviaBensFonte`, que recebe a UF por `$alvo['uf']`: o
     * requisito extra viaja no alvo, coletado pela tela antes do POST.
     */
    /** Mesma correção do `/email`: a pergunta é a PLACA, não o documento do alvo. */
    protected function mensagemNaoEncontrado(): string
    {
        return 'O registro do Detran não tem veículo para esta placa.';
    }

    public function params(array $alvo): array
    {
        return ['argumento' => (string) $this->placa($alvo)];
    }

    /** Sem placa válida não sai do lugar — recusar aqui é de graça, recusar depois custa consulta. */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->placa($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta confirmação parte de uma placa. '.ComandoSkynet::Placa->exigencia();
    }

    public function motivoSemReteste(): string
    {
        return 'A origem desta consulta responde por mensagem, e uma tentativa sem resposta pode ter '
            .'sido entregue mesmo assim — repetir sozinho mandaria a mesma pergunta duas vezes. '
            .'O valor foi devolvido integralmente ao seu saldo; refazer a consulta é um clique seu.';
    }

    /**
     * A placa canônica do alvo (caixa alta, sem hífen), ou `null` quando não veio ou não é placa.
     *
     * Aceita `placa` e `identificador` porque o clique nasce no bem do canvas, cujo identificador
     * É a placa — assim a tela não precisa renomear o campo para chamar esta fonte.
     */
    private function placa(array $alvo): ?string
    {
        $bruto = trim((string) ($alvo['placa'] ?? $alvo['identificador'] ?? ''));

        return $bruto === '' ? null : ComandoSkynet::Placa->normalizar($bruto);
    }

    /**
     * 🔴 **O documento do proprietário sai INTEIRO, de propósito.** Duas razões: (1) é ele que
     * decide, na comparação com o documento do alvo, se o bem ainda é patrimônio ou virou
     * `ex_proprietario` — máscara não casa com máscara sem virar indício; (2) num pedido de fraude
     * à execução o adquirente é PARTE, e identificá-lo é o objeto da consulta, não um efeito
     * colateral dela. Mascarar o CPF ao lado do nome completo, que também vai por extenso,
     * protegeria a aparência e mais nada. É a mesma posição que a ficha de `/cpf3` já pratica com
     * os parentes — e o oposto do que ela faz com vizinhos, descartados por não terem ligação
     * nenhuma com o caso. O controle real está antes: `advocacia.fontes_sensiveis` gate a fonte e
     * `telegram.skynet.exigir_finalidade` obriga a declarar para quê, com registro.
     */
    protected function mapearSucesso(array $e): array
    {
        $proprietario = is_array($e['proprietario'] ?? null) ? $e['proprietario'] : [];
        $possuidor = is_array($e['possuidor'] ?? null) ? $e['possuidor'] : [];

        $nome = $proprietario['nome'] ?? null;
        $documento = $proprietario['documento'] ?? null;

        // Proprietário e possuidor divergem em alienação fiduciária, leasing e consórcio — e é
        // exatamente aí que a penhora não presta. Só vale mostrar o par quando ele DIVERGE;
        // repetir a mesma pessoa duas vezes na tela é ruído.
        $possuidorDiverge = ($possuidor['documento'] ?? null) !== null
            && ($possuidor['documento'] ?? null) !== $documento;

        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 1,

            'placa' => $e['placa'] ?? null,
            'situacao' => Veiculo::termo($e['situacao'] ?? null),
            'chassi' => $e['chassi'] ?? null,
            'renavam' => $e['renavam'] ?? null,
            'marca_modelo' => $e['marca_modelo'] ?? null,
            'cor' => $e['cor'] ?? null,
            'ano_fabricacao' => $e['ano_fabricacao'] ?? null,
            'ano_modelo' => $e['ano_modelo'] ?? null,
            'municipio' => $e['municipio'] ?? null,
            'uf' => $e['uf'] ?? null,
            // Mesmo tratamento dos dois de cima: sem underline `termo()` devolve o valor
            // intocado, então isto é seguro e cobre o enum que a origem inventar amanhã.
            'tipo_veiculo' => Veiculo::termo($e['tipo_veiculo'] ?? null),
            'especie' => Veiculo::termo($e['especie'] ?? null),
            'combustivel' => Veiculo::termo($e['combustivel'] ?? null),
            'origem' => Veiculo::termo($e['origem'] ?? null),

            'proprietario_nome' => $nome,
            'proprietario_documento' => $documento,
            'possuidor_nome' => $possuidorDiverge ? ($possuidor['nome'] ?? null) : null,
            'possuidor_documento' => $possuidorDiverge ? ($possuidor['documento'] ?? null) : null,

            // Teto da posse atual — ver o cabeçalho da classe antes de reusar este campo.
            'emissao_ultimo_crv' => $e['emissao_ultimo_crv'] ?? null,
            'atualizado_em' => $e['atualizado_em'] ?? null,

            'restricoes' => array_values(array_filter(array_map(
                fn ($restricao) => Veiculo::termo($restricao),
                (array) ($e['restricoes'] ?? []),
            ))),
            'total_restricoes' => count((array) ($e['restricoes'] ?? [])),

            'mensagem' => $this->mensagem($nome, $e['emissao_ultimo_crv'] ?? null),
        ];
    }

    /** Um veículo, não uma relação: o corpo do comprovante é a ficha, e as restrições são lista. */
    public function colunasComprovante(): array
    {
        return [];
    }

    /**
     * 🔴 **A ordem aqui é a ordem em que a penhora se decide, e ela não é a ordem da resposta do bot.**
     *
     * O bot devolve placa, situação, marca, cor, combustível, ano e — no meio disso — as restrições.
     * Numa execução, cor e combustível são ruído: quem lê está decidindo se existe o que penhorar, e
     * essa decisão tem dois insumos. **Restrição** (alienação fiduciária significa que o carro é do
     * banco; bloqueio judicial significa que outro credor chegou antes) e **quem é o dono hoje**.
     * Depois vem a data do CRV, que é o argumento de fraude à execução. O resto identifica o bem, e
     * vai por último porque só importa depois de decidido ir atrás dele.
     *
     * ⚠️ A ressalva do CRV é colada na data, nunca num rodapé: lida sozinha, "21/02/2024" vira
     * "data da venda" na cabeça de quem lê, e o campo não diz isso.
     */
    public function fichasComprovante(array $bloco): array
    {
        $restricoes = array_values(array_filter(array_map(
            fn ($r) => trim((string) $r),
            (array) ($bloco['restricoes'] ?? []),
        )));

        return [[
            'titulo' => 'Veículo e proprietário',
            'itens' => [
                ['rotulo' => 'Placa', 'valor' => (string) ($bloco['placa'] ?? ''), 'mono' => true],
                [
                    'rotulo' => 'Restrições no registro',
                    // "Nenhuma restrição registrada" é AFIRMAÇÃO, e ela vale dinheiro: separa um bem
                    // penhorável de um bem do banco. Deixar o campo sumir quando não há restrição
                    // faria o leitor concluir que ninguém olhou.
                    'valor' => $restricoes === [] ? 'Nenhuma restrição registrada' : implode(' · ', $restricoes),
                    'nota' => $restricoes === []
                        ? 'A base não registra restrição para este veículo na data da consulta.'
                        : 'Alienação fiduciária, arrendamento e reserva de domínio significam que a '
                            .'propriedade não é de quem consta como proprietário; bloqueio judicial '
                            .'indica constrição anterior.',
                ],
                ['rotulo' => 'Proprietário atual', 'valor' => (string) ($bloco['proprietario_nome'] ?? '')],
                ['rotulo' => 'CPF/CNPJ do proprietário', 'valor' => (string) ($bloco['proprietario_documento'] ?? ''), 'mono' => true],
                // Só aparecem quando DIVERGEM — a fonte já manda `null` caso contrário. Divergência
                // é exatamente o caso em que o carro está com o alvo e não é dele.
                ['rotulo' => 'Possuidor', 'valor' => (string) ($bloco['possuidor_nome'] ?? '')],
                ['rotulo' => 'CPF/CNPJ do possuidor', 'valor' => (string) ($bloco['possuidor_documento'] ?? ''), 'mono' => true],
                [
                    'rotulo' => 'Emissão do último CRV',
                    'valor' => (string) ($bloco['emissao_ultimo_crv'] ?? ''),
                    'nota' => 'TETO da posse atual, não data de venda: o CRV é reemitido a cada '
                        .'transferência, mas também em segunda via, mudança de característica e '
                        .'mudança de município. Indício datado para fraude à execução (art. 792 '
                        .'CPC); a prova é o prontuário do Detran.',
                ],
                ['rotulo' => 'Situação do veículo', 'valor' => (string) ($bloco['situacao'] ?? '')],
                ['rotulo' => 'Marca e modelo', 'valor' => (string) ($bloco['marca_modelo'] ?? '')],
                ['rotulo' => 'Ano fabricação/modelo', 'valor' => trim(implode('/', array_filter([
                    $bloco['ano_fabricacao'] ?? null, $bloco['ano_modelo'] ?? null,
                ])), '/')],
                ['rotulo' => 'Cor', 'valor' => (string) ($bloco['cor'] ?? '')],
                ['rotulo' => 'Chassi', 'valor' => (string) ($bloco['chassi'] ?? ''), 'mono' => true],
                ['rotulo' => 'RENAVAM', 'valor' => (string) ($bloco['renavam'] ?? ''), 'mono' => true],
                ['rotulo' => 'Município de registro', 'valor' => trim(implode('/', array_filter([
                    $bloco['municipio'] ?? null, $bloco['uf'] ?? null,
                ])), '/')],
                ['rotulo' => 'Base atualizada em', 'valor' => (string) ($bloco['atualizado_em'] ?? '')],
            ],
        ]];
    }

    /**
     * A frase do card. Diz de quem é HOJE e desde quando NO MÁXIMO — sem prometer data de venda,
     * que é o que o campo não entrega.
     */
    private function mensagem(?string $nome, ?string $crv): string
    {
        if ($nome === null) {
            return 'O registro do veículo foi localizado, mas a origem não informou o proprietário.';
        }

        $frase = "O veículo consta hoje em nome de {$nome}.";

        if ($crv !== null) {
            $frase .= " O último Certificado de Registro do Veículo foi emitido em {$crv} — o "
                .'proprietário atual o detém desde, no máximo, essa data. O CRV também é reemitido '
                .'em segunda via e mudança de município, então a data é indício, não prova de '
                .'transferência.';
        }

        return $frase;
    }
}
