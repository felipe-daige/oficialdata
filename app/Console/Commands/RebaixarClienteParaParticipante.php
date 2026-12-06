<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\Participante;
use App\Support\PapelParticipante;
use App\Support\VinculoParticipante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Desfaz o caminho inverso da invariável de identidade: um documento que virou CLIENTE mas é só
 * ALVO DE CONSULTA volta a ser PARTICIPANTE da empresa própria do usuário.
 *
 * Existe porque o modal de alvo avulso (`ConsultaController::resolverAlvo`) oferece "Cadastrar como
 * Cliente" no mesmo nível das outras duas opções, e é a única que não pede nada além do clique —
 * então CPF/CNPJ consultados por diligência ("Curiosidade", "Investigação") entravam na carteira.
 * Cliente é, por definição do produto, quem o USUÁRIO gerencia; contraparte consultada não é.
 *
 * A consolidação oposta (participante → cliente) mora no SQL, em
 * `database/sql/identidade_cliente_participante.sql`, porque roda em TRIGGER. Esta aqui é
 * operação manual e pontual, então vive num comando: dry-run por padrão, `--force` executa.
 *
 * Recusa o rebaixamento quando o cliente tem LASTRO de carteira (participantes próprios,
 * escrituração, notas, catálogo, certificado): nesses casos ele é cliente de verdade e o
 * rebaixamento perderia dado.
 */
class RebaixarClienteParaParticipante extends Command
{
    protected $signature = 'clientes:rebaixar-participante
        {clientes?* : IDs dos clientes a rebaixar}
        {--user= : em vez de IDs, seleciona todo cliente desse usuário criado por alvo avulso de consulta}
        {--force : executa de verdade (sem esta flag o comando só simula)}';

    protected $description = 'Rebaixa Cliente que na verdade é alvo de consulta para Participante da empresa própria';

    /**
     * Tabelas que provam CARTEIRA (o cliente é gerido de verdade). Qualquer linha aqui bloqueia
     * o rebaixamento — não existe coluna de participante pra onde levar esse dado.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const LASTRO_CARTEIRA = [
        ['participantes', 'cliente_id'],
        ['efd_importacoes', 'cliente_id'],
        ['xml_importacoes', 'cliente_id'],
        ['efd_notas', 'cliente_id'],
        ['xml_notas', 'cliente_id'],
        ['efd_catalogo_itens', 'cliente_id'],
        ['efd_catalogo_historico', 'cliente_id'],
        ['efd_apuracoes_contribuicoes', 'cliente_id'],
        ['efd_apuracoes_icms', 'cliente_id'],
        ['efd_retencoes_fonte', 'cliente_id'],
        ['efd_estoque', 'cliente_id'],
        ['certificados_digitais', 'cliente_id'],
        ['nfe_consultas', 'cliente_id'],
        ['cte_consultas', 'cliente_id'],
        // Sensível: nominal no bloqueio, nunca diluído num "e mais N tabelas".
        ['priv_docs', 'cliente_id'],
        ['priv_cpf_cadastro', 'cliente_id'],
        ['priv_cpf_operacoes', 'cliente_id'],
        ['priv_cpf_relacionamentos', 'cliente_id'],
        ['calculos_atualizacao', 'cliente_id'],
        ['calculos_custo_processo', 'cliente_id'],
    ];

    public function handle(): int
    {
        $ids = $this->resolverIds();

        if ($ids === []) {
            $this->warn('Nenhum cliente selecionado.');

            return self::SUCCESS;
        }

        $executar = (bool) $this->option('force');

        if (! $executar) {
            $this->warn('MODO SIMULAÇÃO, nada é gravado. Repita com --force para executar.');
        }

        $ok = 0;
        $bloqueados = 0;

        foreach ($ids as $id) {
            $cliente = Cliente::find($id);

            if (! $cliente) {
                $this->line("  <fg=red>✗</> cliente {$id}: não encontrado");
                $bloqueados++;

                continue;
            }

            $rotulo = trim((string) ($cliente->razao_social ?: $cliente->nome)) ?: $cliente->documento;
            $this->line("<options=bold>cliente {$cliente->id}</>: {$rotulo} ({$cliente->documento})");

            if ($motivo = $this->bloqueio($cliente)) {
                $this->line("  <fg=red>✗</> bloqueado: {$motivo}");
                $bloqueados++;

                continue;
            }

            $movimentos = $this->movimentos($cliente->id);
            foreach ($movimentos as $alvo => $qtd) {
                $this->line("  · {$alvo}: {$qtd}");
            }

            if (! $executar) {
                $this->line('  <fg=yellow>→</> viraria participante da empresa própria');
                $ok++;

                continue;
            }

            $participanteId = DB::transaction(fn () => $this->rebaixar($cliente));
            $this->line("  <fg=green>✓</> rebaixado → participante {$participanteId}");
            $ok++;
        }

        $this->newLine();
        $this->info(($executar ? 'Rebaixados: ' : 'Rebaixáveis: ')."{$ok} · bloqueados: {$bloqueados}");

        return $bloqueados === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<int, int> */
    private function resolverIds(): array
    {
        $ids = array_map('intval', (array) $this->argument('clientes'));

        if ($ids !== []) {
            return $ids;
        }

        $userId = (int) $this->option('user');

        if ($userId <= 0) {
            return [];
        }

        // O alvo avulso carimba a procedência em `origem_ref.fonte`; clientes anteriores a esse
        // carimbo não são varridos automaticamente — passar o ID à mão é a saída consciente.
        return Cliente::where('user_id', $userId)
            ->where('is_empresa_propria', false)
            ->whereRaw("origem_ref->>'fonte' = ?", ['consulta_alvo_avulso'])
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function bloqueio(Cliente $cliente): ?string
    {
        if ($cliente->is_empresa_propria) {
            return 'é a empresa própria do usuário';
        }

        $empresa = $cliente->user?->empresaPropria();

        if (! $empresa) {
            return 'usuário não tem empresa própria para receber o participante';
        }

        if ($empresa->id === $cliente->id) {
            return 'é a empresa própria do usuário';
        }

        foreach (self::LASTRO_CARTEIRA as [$tabela, $coluna]) {
            $qtd = DB::table($tabela)->where($coluna, $cliente->id)->count();

            if ($qtd > 0) {
                return "tem lastro de carteira em {$tabela}.{$coluna} ({$qtd})";
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function movimentos(int $clienteId): array
    {
        $contagens = [];

        foreach ([
            'alertas', 'bens_encontrados', 'certidoes', 'certidao_pedidos', 'consulta_lotes',
            'consulta_resultados', 'monitoramento_assinaturas', 'monitoramento_consultas',
            'participante_scores', 'processos', 'vigilancias_parte', 'whatsapp_conversas',
        ] as $tabela) {
            $qtd = DB::table($tabela)->where('cliente_id', $clienteId)->count();

            if ($qtd > 0) {
                $contagens[$tabela] = $qtd;
            }
        }

        return $contagens;
    }

    /** Cria (ou reusa) o participante, transfere os vínculos e apaga o cliente. */
    private function rebaixar(Cliente $cliente): int
    {
        $empresa = $cliente->user->empresaPropria();

        $participante = Participante::firstOrNew([
            'user_id' => $cliente->user_id,
            'documento' => $cliente->documento,
        ]);

        if (! $participante->exists) {
            $participante->fill([
                'cliente_id' => $empresa->id ?? VinculoParticipante::donoPadrao($cliente->user),
                'tipo_documento' => $cliente->tipo_pessoa,
                'razao_social' => $cliente->razao_social ?: $cliente->nome,
                'nome_fantasia' => $cliente->nome_fantasia,
                'situacao_cadastral' => $cliente->situacao_cadastral,
                'regime_tributario' => $cliente->regime_tributario,
                'regime_tributario_nota' => $cliente->regime_tributario_nota,
                'regime_tributario_origem' => $cliente->regime_tributario_origem,
                'uf' => $cliente->uf,
                'cep' => $cliente->cep,
                'municipio' => $cliente->municipio,
                'telefone' => $cliente->telefone,
                'crt' => $cliente->crt,
                'inscricao_estadual' => $cliente->inscricao_estadual,
                'inscricao_municipal' => $cliente->inscricao_municipal,
                'codigo_municipal' => $cliente->codigo_municipal,
                'endereco' => $cliente->endereco,
                'numero' => $cliente->numero,
                'complemento' => $cliente->complemento,
                'bairro' => $cliente->bairro,
                'capital_social' => $cliente->capital_social,
                'natureza_juridica' => $cliente->natureza_juridica,
                'porte' => $cliente->porte,
                'data_inicio_atividade' => $cliente->data_inicio_atividade,
                'cnae_principal' => $cliente->cnae_principal,
                'cnae_principal_descricao' => $cliente->cnae_principal_descricao,
                'cnaes_secundarios' => $cliente->cnaes_secundarios,
                'qsa' => $cliente->qsa,
                'origem_tipo' => 'MANUAL',
                // Preserva a declaração de finalidade (LGPD) feita na criação do alvo.
                'origem_ref' => $cliente->origem_ref,
                // Alvo de consulta é diligência, não relação comercial — mesmo papel que
                // `ConsultaController::adicionarCnpj` dá a CNPJ digitado no painel.
                'papel' => PapelParticipante::INVESTIGADO,
            ]);

            // Fora do fillable, mas o dado existe nas duas tabelas.
            $participante->cnpj_matriz = $cliente->cnpj_matriz;
            $participante->suframa = $cliente->suframa;
            $participante->save();
        }

        $this->transferirVinculos($cliente->id, $participante->id, (int) $cliente->user_id);
        $this->carimbarUltimaConsulta($participante);

        // Só agora: os ON DELETE CASCADE (consulta_resultados, participante_scores,
        // vigilancias_parte) já não alcançam nada — tudo aponta pro participante.
        $cliente->delete();

        return (int) $participante->id;
    }

    /**
     * `clientes` não tem `ultima_consulta_em` — quem responde "quando foi consultado" do lado do
     * cliente é o documento em `consulta_resultados`. Do lado do participante a coluna É a fonte
     * (`ParticipanteController` filtra e rotula por ela), então sem este carimbo o alvo recém
     * rebaixado aparece "Nunca consultado" com o histórico inteiro embaixo.
     */
    private function carimbarUltimaConsulta(Participante $participante): void
    {
        $doScore = DB::table('participante_scores')
            ->where('participante_id', $participante->id)
            ->value('ultima_consulta_em');

        $doResultado = DB::table('consulta_resultados')
            ->where('participante_id', $participante->id)
            ->max('consultado_em');

        $ultima = max((string) $doScore, (string) $doResultado);

        if ($ultima !== '') {
            $participante->forceFill(['ultima_consulta_em' => $ultima])->save();
        }
    }

    private function transferirVinculos(int $clienteId, int $participanteId, int $userId): void
    {
        // `alertas`, `processos` e `whatsapp_conversas` não têm unique que envolva a parte: troca direta.
        DB::table('alertas')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('processos')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        // A conversa de WhatsApp vinculada ao cliente: sem esta troca, o `nullOnDelete` da FK soltava
        // o vínculo quando o cliente era apagado, e a conversa ficava sem dono no cadastro.
        DB::table('whatsapp_conversas')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('certidao_pedidos')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante']);

        // O lote guarda o CONTEXTO de cliente e não tem coluna de participante; o histórico do
        // alvo sobrevive em consulta_resultados, que passa a apontar pro participante.
        DB::table('consulta_lotes')->where('cliente_id', $clienteId)->update(['cliente_id' => null]);

        // Daqui pra baixo, unique parcial no lado do participante: linha que colidiria é
        // descartada (o lado do participante, quando já existe, é o mais recente).
        DB::table('consulta_resultados')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('consulta_resultados as d')
                ->whereColumn('d.consulta_lote_id', 'consulta_resultados.consulta_lote_id')
                ->where('d.participante_id', $participanteId))
            ->delete();
        DB::table('consulta_resultados')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('participante_scores')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('participante_scores as d')
                ->where('d.participante_id', $participanteId))
            ->delete();
        DB::table('participante_scores')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('certidoes')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('certidoes as d')
                ->where('d.user_id', $userId)
                ->where('d.alvo_tipo', 'participante')
                ->whereColumn('d.alvo_documento', 'certidoes.alvo_documento')
                ->whereColumn('d.tipo', 'certidoes.tipo'))
            ->delete();
        DB::table('certidoes')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante']);

        DB::table('vigilancias_parte')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('vigilancias_parte as d')
                ->where('d.user_id', $userId)
                ->where('d.participante_id', $participanteId)
                ->whereColumn('d.tribunal', 'vigilancias_parte.tribunal')
                ->whereColumn('d.grau', 'vigilancias_parte.grau'))
            ->delete();
        DB::table('vigilancias_parte')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('monitoramento_assinaturas')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('monitoramento_assinaturas as d')
                ->where('d.participante_id', $participanteId)
                ->whereColumn('d.plano_id', 'monitoramento_assinaturas.plano_id'))
            ->delete();
        DB::table('monitoramento_assinaturas')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('monitoramento_consultas')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId]);

        DB::table('bens_encontrados')->where('cliente_id', $clienteId)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('bens_encontrados as d')
                ->where('d.user_id', $userId)
                ->where('d.alvo_tipo', 'participante')
                ->whereColumn('d.alvo_documento', 'bens_encontrados.alvo_documento')
                ->whereColumn('d.tipo', 'bens_encontrados.tipo')
                ->whereColumn('d.identificador', 'bens_encontrados.identificador'))
            ->delete();
        DB::table('bens_encontrados')->where('cliente_id', $clienteId)
            ->update(['cliente_id' => null, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante']);
    }
}
