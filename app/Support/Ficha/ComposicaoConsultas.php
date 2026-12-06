<?php

namespace App\Support\Ficha;

use Illuminate\Validation\ValidationException;

/** Modelos editáveis. Uma seleção com uma única fonte representa a consulta avulsa. */
final class ComposicaoConsultas
{
    public const FONTES = [
        'participacao_societaria' => 'Empresas em que o CPF ou CNPJ participa',
        'investigativa_cpf' => 'Dados cadastrais associados ao CPF',
        'busca_cpf_por_nome' => 'Pesquisa de CPF por nome',
        'titular_telefone' => 'Cadastro associado ao telefone',
        'titular_email' => 'Cadastro associado ao e-mail',
        'confirmacao_veicular' => 'Consulta de veículo pela placa',
        'protestos' => 'Protestos por CPF ou CNPJ',
    ];

    public const MODELOS = [
        'pessoa' => ['investigativa_cpf', 'participacao_societaria', 'protestos'],
        'empresa' => ['participacao_societaria', 'protestos'],
    ];

    /**
     * As fontes permitidas são resolvidas pelo chamador para a conta que compra.
     * Revalidar antes da cobrança mesmo quando a seleção nasceu de um modelo.
     *
     * @param list<string> $selecionadas
     * @param list<string> $permitidas
     * @return list<string>
     */
    public static function selecionar(array $selecionadas, array $permitidas): array
    {
        if ($selecionadas === [] || ! array_is_list($selecionadas)) {
            throw ValidationException::withMessages(['consultas' => 'Escolha pelo menos uma consulta.']);
        }

        foreach ($selecionadas as $chave) {
            if (! is_string($chave) || ! isset(self::FONTES[$chave]) || ! in_array($chave, $permitidas, true)) {
                throw ValidationException::withMessages(['consultas' => 'Uma das consultas está indisponível para esta conta.']);
            }
        }

        return array_values(array_unique($selecionadas));
    }
}
