<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Base das DUAS certidões de 2º grau do TJRS "para os efeitos de verificação de enquadramento na
 * Lei Complementar 135/2010" (`tipoDocumento` 1 e 10) — **só pessoa física**.
 *
 * 🔴 **Não são a certidão cível/criminal de 2º grau genérica, e vender como se fossem seria
 * vender um "nada consta" que o documento não dá.** O próprio PDF declara: *"A presente certidão
 * não atesta, necessariamente, a existência de condenações"* e *"são listados na presente certidão
 * todos os processos … que, EM TESE, seriam passíveis de gerar inelegibilidade em virtude de
 * condenação por órgão colegiado. O enquadramento, ou não, … ficará sob a análise da Justiça
 * Eleitoral."* A cível ainda exclui as classes incidentais e as das Vice-Presidências.
 *
 * 🔴 **O formulário delas não tem campo de CNPJ nem de ENDEREÇO.** Endereço não é cobrado de
 * pessoa física em fonte nenhuma do TJRS — ver a nota em `TjrsDistribuicaoFonteBase::faltando()`.
 *
 * 🔴 **RG é obrigatório** (sem ele a origem recusa, medido) — e é também a ÚNICA âncora de
 * identidade destes documentos, porque eles não imprimem CPF. A conferência por RG mora na
 * `TjrsDistribuicaoFonteBase::divergencia()`, e ela existe por causa do achado abaixo.
 *
 * ⚠️ **O nome impresso é o do CADASTRO DO TRIBUNAL, não o que enviamos.** Medido em 2026-09-21 na
 * cível: enviado "FELIPE DEVECCHI DAIGE" / mãe "SAMIRA DEVECCHI DAIGE", o PDF voltou com "FELIPE
 * DEVECCHI MOSER" / "SAMIRA DEVECCHI", duas vezes seguidas. Ou seja, o 2º grau resolve a PESSOA
 * pelo RG — o oposto do 1º grau, que pesquisa pelo nome que mandamos. É identidade melhor, e ao
 * mesmo tempo é o motivo de o card precisar avisar que o nome do documento pode divergir do
 * cadastro do cliente.
 */
abstract class TjrsInelegibilidadeFonteBase extends TjrsDistribuicaoFonteBase
{
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /** Sem sexo, nacionalidade e estado civil: a qualificação do 2º grau é mais curta. */
    protected function requisitosPf(): array
    {
        return ['rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'];
    }

    protected function mensagemNegativa(): string
    {
        return 'O TJRS não localizou, no 2º grau, '.$this->objeto().' em nome da parte, entre as '
            .'classes que EM TESE gerariam inelegibilidade pela LC 135/2010. 🔴 O documento não '
            .'atesta a inexistência de condenações, e quem enquadra é a Justiça Eleitoral.';
    }
}
