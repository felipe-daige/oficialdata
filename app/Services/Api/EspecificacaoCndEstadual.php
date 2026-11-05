<?php

namespace App\Services\Api;

/** Integração estadual própria em manutenção; mesma chave comercial e cobrança comum. */
class EspecificacaoCndEstadual extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'cnd-estadual';
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_estadual';
    }

    public function nome(): string
    {
        return 'CND Estadual — execução própria por UF';
    }

    public function somenteAdmin(): bool
    {
        return true;
    }

    public function resumo(): string
    {
        return 'Em manutenção: emissão própria por UF e documentos arquivados. Abertura conjunta pendente.';
    }

    public function descricao(): array
    {
        return [$this->resumo(), 'UFs e alvos dependem de homologação e liberação específicas. Não há fallback pago. '
            .'Escopo, identidade, prazo e ressalvas são os do documento de cada estado; uma negativa não comprova cobertura integral. '
            .'PE continua bloqueado por equivalência: o documento próprio cobre dívida ativa e é inválido para licitação pública.'];
    }

    protected function jurisdicao(): array
    {
        return ['MG', 'RS', 'GO', 'BA', 'MS', 'MT', 'MA', 'AP', 'SP', 'PB', 'DF', 'AM', 'CE', 'AL', 'SC', 'RR', 'SE'];
    }

    protected function nomeOrgao(): string
    {
        return 'Fazendas e Procuradorias estaduais';
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Documento válido do alvo. Cada UF admite somente os tipos e alvos homologados.', 'exemplo' => '63112970000107'],
            ['nome' => 'uf', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'UF da certidão; orçamento recusa UF sem caminho próprio liberado.', 'exemplo' => 'PB'],
            ['nome' => 'finalidade', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'Finalidade declarada, obrigatória no primeiro cadastro de pessoa física.', 'exemplo' => 'Análise fiscal autorizada'],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'versao', 'tipo' => 'string', 'descricao' => 'v1.'],
            ['caminho' => 'uf', 'tipo' => 'string', 'descricao' => 'UF efetivamente consultada.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Classificação do documento; pode haver restrição ou desfecho sem PDF.'],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Controle do documento original.'],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'nulo' => true, 'descricao' => 'Data de emissão ISO-8601.'],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'nulo' => true, 'descricao' => 'Data ISO-8601; quando calculada, validade_calculada informa.'],
            ['caminho' => 'validade_calculada', 'tipo' => 'boolean', 'nulo' => true, 'descricao' => 'Indica cálculo pelo prazo literal do original.'],
            ['caminho' => 'escopo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Escopo estruturado quando medido. Consulte também mensagem e PDF.'],
            ['caminho' => 'situacao_origem', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Situação literal quando disponível.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Escopo e ressalvas, inclusive restrições de licitação.'],
            ['caminho' => 'documento_url', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Download autenticado do documento arquivado; em AM/CE é impressão PDF derivada. Não emite nem cobra novamente.'],
            ['caminho' => 'documento_formato_original', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, html: bytes oficiais preservados.'],
            ['caminho' => 'documento_pdf_tipo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, impressao_derivada; documento_url baixa esta impressão.'],
            ['caminho' => 'documento_original_url', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, download autenticado do HTML original, sem emitir.'],
        ];
    }

    public function projetarResposta(array $dados): array
    {
        $r = ['versao' => 'v1', 'uf' => $dados['uf'] ?? null, 'status' => $dados['status'] ?? 'INDETERMINADO',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null, 'emissao_data' => $this->dataIso($dados['emissao_data'] ?? null),
            'data_validade' => $this->dataIso($dados['data_validade'] ?? null), 'validade_calculada' => $dados['validade_calculada'] ?? null,
            'escopo' => $dados['escopo'] ?? null, 'situacao_origem' => $dados['situacao_origem'] ?? null,
            'mensagem' => $dados['mensagem'] ?? '', 'documento_url' => $dados['documento_url'] ?? null];
        $r += ['documento_formato_original' => $dados['documento_formato_original'] ?? null,
            'documento_pdf_tipo' => $dados['documento_pdf_tipo'] ?? null,
            'documento_original_url' => $dados['documento_original_url'] ?? null];

        return $r;
    }

    private function dataIso(mixed $data): ?string
    {
        if (! is_string($data)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, $data);
            if ($d && $d->format($formato) === $data) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'];
    }

    public function exemploResposta(): array
    {
        return ['code' => 202, 'code_message' => 'Consulta aceita e em execução.',
            'data' => [['protocolo' => '123', 'estado' => 'processando', 'consultar_em' => '/v1/consultas/123']]];
    }

    public function notas(): array
    {
        return [['titulo' => 'Operação e manutenção', 'nivel' => 'atencao', 'paragrafos' => [
            'Orçar não emite. POST aceito inicia uma operação; GET acompanha e baixa sem emitir novamente.',
            'Gates fechados e abertura conjunta pendente. Integração em teste interno não comprova capacidade, disponibilidade ou equivalência de cobertura.',
        ]]];
    }
}
