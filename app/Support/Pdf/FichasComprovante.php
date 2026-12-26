<?php

namespace App\Support\Pdf;

use App\Support\HoraBr;
use App\Support\TextoOficial;
use App\Support\Uf;

/** Prepara seções de rótulos, valores e listas, inclusive as de FonteComprovanteFicha. */
final class FichasComprovante
{
    public static function de(string $chave, array $dados, bool $anexo): array
    {
        $fichas = (array) ($dados['fichas'] ?? []);
        if ($chave === 'pesquisa_previa_bens') {
            $fichas[] = self::pesquisaPrevia($dados);
        }
        if ($chave === 'participacao_societaria') {
            $fichas[] = self::secao('Alcance da Pesquisa', [
                'Competência da Base' => $dados['competencia_br'] ?? null,
                'Critério de Busca' => $dados['criterio'] ?? null,
                'Grau de Confiança' => $dados['confianca'] ?? null,
            ]);
        }
        if ($chave === 'cadastro' && ! $fichas) {
            $fichas[] = self::secao('Dados Cadastrais', [
                'Nome Fantasia' => $dados['nome_fantasia'] ?? null,
                'Abertura' => $dados['data_inicio_atividade'] ?? $dados['abertura'] ?? null,
                'Capital Social' => $dados['capital_social'] ?? null,
                'Natureza Jurídica' => $dados['natureza_juridica'] ?? null,
                'Porte' => $dados['porte'] ?? null,
                'Telefone' => $dados['telefone'] ?? $dados['ddd_telefone_1'] ?? null,
                'Atividade Principal' => $dados['cnae_fiscal_descricao'] ?? null,
                'Endereço' => $dados['endereco'] ?? null,
            ]);
            if (! empty($dados['qsa'])) {
                $fichas[] = ['titulo' => 'Quadro de Sócios', 'listas' => [[
                    'linhas' => array_map(static fn ($s) => implode(', ', array_filter([
                        TextoOficial::nomeEntidade($s['nome_socio'] ?? $s['nome'] ?? null, $s['tipo'] ?? $s['cpf_cnpj'] ?? $s['cnpj_cpf_do_socio'] ?? $s['cpf_cnpj_socio'] ?? $s['documento'] ?? null),
                        $s['qualificacao_socio'] ?? $s['qualificacao'] ?? null,
                    ])), (array) $dados['qsa']),
                ]]];
            }
        }
        if ($anexo) {
            $fichas[] = self::secao('Documento Emitido pelo Órgão', [
                'Tipo' => $dados['tipo_certidao'] ?? $dados['status'] ?? null,
                'Emitido em' => $dados['data_emissao'] ?? $dados['emissao_data'] ?? $dados['emissao'] ?? null,
                'Validade' => $dados['data_validade'] ?? $dados['validade'] ?? null,
                'Código de Controle' => $dados['codigo_controle'] ?? $dados['certidao_codigo'] ?? $dados['numero_certidao'] ?? $dados['codigo_autenticidade'] ?? null,
                'Protocolo' => $dados['protocolo'] ?? null,
            ]);
        }

        $secoes = [];
        foreach ($fichas as $ficha) {
            $linhas = $linha = [];
            foreach ($ficha['itens'] ?? [] as $item) {
                $rotulo = (string) ($item['rotulo'] ?? '');
                $valor = TextoComprovante::valor($rotulo, $item['valor'] ?? '');
                if ($valor === '') {
                    continue;
                }
                $nota = $item['nota'] ?? '';
                $mono = ! empty($item['mono']) || preg_match('/cpf|cnpj|código|protocolo|telefone|matrícula|valor|capital|^ip$/iu', $rotulo);
                $largo = $nota || mb_strlen($valor) > 27 || mb_strlen($rotulo) > 31 || str_contains($valor, '@');
                if ($largo && $linha) {
                    $linhas[] = $linha;
                    $linha = [];
                }
                $linha[] = compact('rotulo', 'valor', 'nota', 'mono');
                if ($largo || count($linha) === 3) {
                    $linhas[] = $linha;
                    $linha = [];
                }
            }
            if ($linha) {
                $linhas[] = $linha;
            }

            $listas = [];
            foreach ($ficha['listas'] ?? [] as $lista) {
                $itens = array_filter((array) ($lista['linhas'] ?? []), 'filled');
                if ($itens) {
                    $listas[] = [
                        'titulo' => $lista['titulo'] ?? '',
                        'itens' => array_map(static fn ($v) => TextoComprovante::valor('linha', $v), array_values($itens)),
                    ];
                }
            }
            if ($linhas || $listas) {
                $secoes[] = ['titulo' => $ficha['titulo'] ?? 'Detalhe', 'meta' => $ficha['meta'] ?? null] + compact('linhas', 'listas');
            }
        }

        return $secoes;
    }

    private static function pesquisaPrevia(array $dados): array
    {
        $c = $dados['cobertura'] ?? [];
        $recibo = $dados['recibo'] ?? [];
        $uf = $dados['uf'] ?? '';

        return self::secao('Alcance da Busca por CPF/CNPJ', [
            'Estado Pesquisado' => $uf ? Uf::nome($uf) : null,
            'Protocolo' => $dados['protocolo'] ?? null,
            'Situação na Origem' => $dados['status_origem'] ?? null,
            'Cartórios com Ocorrência' => $c['com_ocorrencia'] ?? null,
            'Sem Ocorrência' => $c['sem_ocorrencia'] ?? null,
            'Indisponíveis' => $c['indisponiveis'] ?? null,
            'Acervo Incompleto' => $c['acervo_incompleto'] ?? null,
            'Linhas na Origem' => $c['linhas_na_origem'] ?? null,
            'Contagem' => ! empty($c['numeros_da_origem']) ? 'Informada pelo ONR' : null,
            'Protocolo do Recibo' => $recibo['protocolo'] ?? null,
            'Valor do Emolumento' => $recibo['valor'] ?? null,
            'Efetivado em' => HoraBr::de($recibo['data_efetivacao'] ?? null, 'd/m/Y \à\s H:i'),
            'Origem do Nome' => ! empty($dados['nome_digitado_manualmente']) ? 'Digitado na solicitação' : null,
            'Finalidade' => $dados['finalidade'] ?? null,
        ]);
    }

    private static function secao(string $titulo, array $campos): array
    {
        $itens = [];
        foreach ($campos as $rotulo => $valor) {
            $itens[] = compact('rotulo', 'valor');
        }

        return compact('titulo', 'itens');
    }
}
