<?php

namespace App\Services\CustoProcesso;

/**
 * Catálogo de linhas de custo sugeridas. Ver docs/produtos/calculos/custo-processo.md.
 *
 * É a resposta à decisão de produto "a gente fornece os campos, o usuário
 * preenche": cada entrada traz a DESCRIÇÃO e o formato da linha (tipo,
 * frequência sugerida, se costuma ser reembolsável) — e nenhum valor. O
 * usuário adiciona com um clique e digita quanto custa na banca dele.
 *
 * Nada aqui vira default de preço. Sugerir R$/hora de advogado seria a mesma
 * inferência que a calculadora recusa fazer.
 */
class CatalogoCustoProcesso
{
    /**
     * @return array<string,array{rotulo:string,nota:string,itens:list<array{descricao:string,tipo:string,frequencia:?string,reembolsavel:bool}>}>
     */
    public static function todos(): array
    {
        return [
            'equipe' => [
                'rotulo' => 'Equipe',
                'nota' => 'Quem trabalha no processo e quanto vale a hora de cada um na sua banca.',
                'itens' => [
                    self::hora('Advogado responsável (sócio)', 'semana'),
                    self::hora('Advogado associado', 'semana'),
                    self::hora('Advogado correspondente', 'total'),
                    self::hora('Estagiário', 'semana'),
                    self::hora('Paralegal / secretária jurídica', 'semana'),
                    self::hora('Perito / consultor contratado', 'total'),
                ],
            ],
            'escritorio' => [
                'rotulo' => 'Escritório',
                'nota' => 'Custo fixo da estrutura. Use a alocação para dizer quanto dele é deste processo.',
                'itens' => [
                    self::mensal('Aluguel'),
                    self::mensal('Condomínio e IPTU'),
                    self::mensal('Energia e água'),
                    self::mensal('Internet e telefone'),
                    self::mensal('Sistema jurídico / gestão de processos'),
                    self::mensal('Push de andamento processual'),
                    self::mensal('Certificado digital'),
                    self::mensal('Contador'),
                    self::mensal('Recepção e limpeza'),
                    self::mensal('Seguro de responsabilidade civil'),
                    self::mensal('Anuidade OAB'),
                ],
            ],
            'deslocamento' => [
                'rotulo' => 'Deslocamento',
                'nota' => 'Audiência, sustentação oral, diligência. Costuma ser reembolsável — confira o contrato.',
                'itens' => [
                    self::avulso('Passagem aérea / rodoviária', true),
                    self::avulso('Hospedagem', true),
                    self::avulso('Diária e alimentação', true),
                    self::avulso('Combustível e pedágio', true),
                    self::avulso('Táxi / aplicativo / estacionamento', true),
                ],
            ],
            'judicial' => [
                'rotulo' => 'Custos judiciais',
                'nota' => 'Desembolsos do processo. Quase sempre reembolsáveis pelo cliente — saem do seu caixa, mas voltam.',
                'itens' => [
                    self::avulso('Custas iniciais', true),
                    self::avulso('Taxa de distribuição', true),
                    self::avulso('Diligência de oficial de justiça', true),
                    self::avulso('Honorários periciais', true),
                    self::avulso('Assistente técnico', true),
                    self::avulso('Preparo recursal', true),
                    self::avulso('Depósito recursal', true),
                    self::avulso('Cópias, autenticação e reconhecimento de firma', true),
                    self::avulso('Certidões', true),
                    self::avulso('Tradução juramentada', true),
                ],
            ],
            'outros' => [
                'rotulo' => 'Outros',
                'nota' => 'Qualquer custo que não caiba nas categorias acima.',
                'itens' => [
                    self::avulso('Linha livre', false),
                ],
            ],
        ];
    }

    /** @return array{descricao:string,tipo:string,frequencia:?string,reembolsavel:bool} */
    private static function hora(string $descricao, string $frequencia): array
    {
        return ['descricao' => $descricao, 'tipo' => 'hora', 'frequencia' => $frequencia, 'reembolsavel' => false];
    }

    /** @return array{descricao:string,tipo:string,frequencia:?string,reembolsavel:bool} */
    private static function mensal(string $descricao): array
    {
        return ['descricao' => $descricao, 'tipo' => 'recorrente', 'frequencia' => null, 'reembolsavel' => false];
    }

    /** @return array{descricao:string,tipo:string,frequencia:?string,reembolsavel:bool} */
    private static function avulso(string $descricao, bool $reembolsavel): array
    {
        return ['descricao' => $descricao, 'tipo' => 'avulso', 'frequencia' => null, 'reembolsavel' => $reembolsavel];
    }
}
