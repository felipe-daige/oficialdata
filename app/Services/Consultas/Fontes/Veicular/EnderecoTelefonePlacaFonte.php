<?php

namespace App\Services\Consultas\Fontes\Veicular;

/**
 * Endereço e telefone do proprietário pela placa (localização) (AppConsultaAi `veicular/auto-endereco-telefone-placa`, entrada por PLACA). Lê `data.Infos[].Data`. Fora de venda: não está
 * em `advocacia.fontes_publicas_liberadas`.
 */
class EnderecoTelefonePlacaFonte extends VeicularInfosFonteBase
{
    public function chave(): string
    {
        return 'veicular_endereco_telefone_placa';
    }

    public function slug(): string
    {
        return 'veicular/auto-endereco-telefone-placa';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.veicular_endereco_telefone_placa', 6.00);
    }

    protected function resumir(array $secoes): array
    {
        // É a fonte de LOCALIZAÇÃO: expõe nome, CPF e os contatos/endereços do dono. Não repassa
        // RG, filiação nem os alertas informativos (signo, idade etc.).
        $p = is_array($secoes['NaturalPersonId'] ?? null) ? $secoes['NaturalPersonId'] : null;

        return [
            'proprietario' => $p === null ? null : $this->campos($p, [
                'nome' => 'Name',
                'documento' => 'CpfNumber',
                'situacao_cpf' => 'CpfSituation',
            ]),
            'enderecos' => $this->linhas($secoes['Address'] ?? null, [
                'logradouro' => 'PublicPlace',
                'numero' => 'Number',
                'complemento' => 'Complement',
                'bairro' => 'District',
                'cidade' => 'City',
                'uf' => 'Uf',
                'cep' => 'Cep',
            ]),
            'telefones' => $this->linhas($secoes['Phone'] ?? null, [
                'ddd' => 'Ddd',
                'numero' => 'Number',
                'tipo' => 'Type',
            ]),
            'emails' => $this->linhas($secoes['Email'] ?? null, ['email' => 'Email']),
        ];
    }
}
