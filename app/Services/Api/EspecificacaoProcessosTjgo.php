<?php

namespace App\Services\Api;

class EspecificacaoProcessosTjgo extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'processos-tjgo';
    }

    public function chaveFonte(): ?string
    {
        return 'tjgo_projudi_processos';
    }

    public function nome(): string
    {
        return 'Processos judiciais — TJGO';
    }

    public function resumo(): string
    {
        return 'Processos públicos por CPF/CNPJ no Projudi TJGO, com busca padrão ou arquivados.';
    }

    public function descricao(): array
    {
        return ['Uma página por consulta, nos graus declarados pelas fichas públicas.',
            'Envie status_processo=arquivado para o recorte explícito; omitir usa a busca padrão. Os recortes podem se sobrepor.',
            'Não é certidão e não garante todo o acervo. Sigilo, acervos físicos e SEEU não estão cobertos.'];
    }

    protected function jurisdicao(): array
    {
        return ['GO'];
    }

    protected function nomeOrgao(): string
    {
        return 'Tribunal de Justiça do Estado de Goiás';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.tjgo.jus.br/';
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function integravel(): bool
    {
        return true;
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Documento completo e válido da parte.', 'exemplo' => '00000000000191'],
            ['nome' => 'pagina', 'tipo' => 'integer', 'obrigatorio' => false, 'descricao' => 'Página1–40; padrão1. Cada página é uma consulta cobrada.', 'exemplo' => 1],
            ['nome' => 'status_processo', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'arquivado para o recorte explícito; omita para padrão. Situação individual vem da ficha atual.', 'exemplo' => 'arquivado'],
            // `finalidade` é exigida pelo cadastro de PF nova (LGPD), não pela origem. Ficou fora
            // desta tabela até 29/10/2026 e era `422` que o integrador não tinha como prever.
            ['nome' => 'finalidade', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Motivo da consulta, em texto livre. Obrigatória (mínimo 10 caracteres) quando cpf_cnpj é um CPF que ainda não está no seu cadastro; sem ela a chamada é recusada com 422, sem cobrança. Para CNPJ, e para CPF já cadastrado, é opcional.', 'exemplo' => 'Localização de bens de réu em execução de título judicial'],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Positiva, Negativa ou Indeterminado no recorte recebido.'],
            ['caminho' => 'registros', 'tipo' => 'array', 'descricao' => 'Processos desta página, com número, situação e instância quando confirmados.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Limites e paginação; não representa total histórico.'],
            ['caminho' => 'pagina_atual', 'tipo' => 'integer', 'descricao' => 'Página efetivamente consultada.'],
            ['caminho' => 'total_paginas', 'tipo' => 'integer', 'descricao' => 'Total de páginas anunciado pela origem para este recorte.'],
            ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Existem páginas adicionais; cada consulta deve ser solicitada separadamente.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '00000000000191', 'status_processo' => 'arquivado', 'pagina' => 1];
    }

    public function exemploResposta(): array
    {
        return ['status' => 'Indeterminado', 'registros' => [], 'mensagem' => 'Exemplo sintético de consulta não confirmada.'];
    }

    public function notas(): array
    {
        return [['titulo' => 'Cobertura e cobrança', 'nivel' => 'info', 'paragrafos' => [
            'Cada POST inicia uma consulta nova e retorna protocolo; acompanhamento usa GET. Exige conta liberada, escopo e saldo.',
            'Uma página por chamada. Não há varredura automática de todas as páginas nesta API; orçamento e execução usam o mesmo critério.',
            'Esta versão aceita CPF/CNPJ. OAB e número são consultas disponíveis na tela/admin, fora deste contrato de API.',
        ]]];
    }
}
