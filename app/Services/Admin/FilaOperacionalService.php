<?php

namespace App\Services\Admin;

use App\Models\AdminPendencia;
use App\Models\CertidaoEmailQuarentena;
use App\Models\ConsultaPendencia;
use App\Models\FontePreco;
use App\Models\IntegracaoStatus;
use App\Models\MovimentacaoRotulo;

/**
 * Tudo que espera uma ação do operador OficialData, num lugar só.
 *
 * Existe porque o console admin tinha as filas espalhadas em 5 telas e a Visão Geral não mostrava
 * nenhuma delas — o operador só descobria dinheiro retido ou fonte vendendo fora do ar clicando aba
 * por aba. Também é a fonte única dos badges da navegação: contagem de badge e contagem da tela
 * saírem de lugares diferentes é como um "18" vermelho sobrevive a uma fila vazia.
 *
 * `bloqueante` separa "alguém está esperando / dinheiro parado" de "custa conversão, não dinheiro"
 * — é o que decide vermelho × âmbar. Fila não-bloqueante pintada de vermelho ensina a ignorar o
 * vermelho, que é como um badge "18" permanente destruiu a utilidade do badge inteiro.
 */
class FilaOperacionalService
{
    /**
     * @return list<array{chave: string, rotulo: string, quantidade: int, detalhe: string, rota: string, bloqueante: bool}>
     */
    public function filas(): array
    {
        $retido = ConsultaPendencia::aguardando()->sum('valor_retido');
        $penduradas = ConsultaPendencia::aguardando()->count();
        $foraDoAr = $this->saudeDasIntegracoes();
        $quarentena = CertidaoEmailQuarentena::acionaveis()->count();
        $vencidas = AdminPendencia::vencidas()->count();
        $abertas = AdminPendencia::abertas()->count();
        $rotulos = MovimentacaoRotulo::where('origem', 'desconhecido')->count();

        // Ordem = custo de deixar parado: dinheiro de cliente > venda que não entrega > cliente
        // esperando documento pago > compromisso interno > melhoria de classificação.
        return [
            [
                'chave' => 'qualificacoes',
                'rotulo' => 'Pedidos de trial',
                'quantidade' => \App\Models\TrialQualificacao::whereIn('status', [\App\Models\TrialQualificacao::RESPONDIDO, ...\App\Models\TrialQualificacao::EM_ATENDIMENTO])->count(),
                'detalhe' => 'Aprovação manual, sem concessão de saldo',
                'rota' => route('app.admin.qualificacoes.index'),
                'bloqueante' => false,
            ],
            [
                'chave' => 'pendencias-fontes',
                'rotulo' => 'Consultas penduradas',
                'quantidade' => $penduradas,
                'detalhe' => $penduradas > 0
                    ? \App\Support\Dinheiro::brl($retido).' retidos aguardando entrega ou estorno'
                    : 'nenhum valor de cliente retido',
                'rota' => route('app.admin.pendencias-fontes.index'),
                'bloqueante' => true,
            ],
            [
                'chave' => 'fontes',
                'rotulo' => 'Integrações com problema',
                'quantidade' => $foraDoAr['problemas'],
                // Fonte fora NÃO cobra e NÃO entrega (`FonteRegistry::indisponivel` barra antes da
                // chamada), então não é dinheiro perdido — mas plataforma fora (pagamento, e-mail)
                // é, e é por isso que a fila conta as duas famílias juntas. `degradado` segue
                // vendendo com aviso: conta, mas não bloqueia.
                'detalhe' => $foraDoAr['problemas'] > 0
                    ? $foraDoAr['fora'].' fora do ar · '.$foraDoAr['instaveis'].' instável(is) · '
                        .$foraDoAr['publicadas_fora'].' publicada(s) no catálogo e bloqueada(s)'
                    : 'todas as origens respondendo',
                'rota' => route('app.admin.fontes.index'),
                'bloqueante' => $foraDoAr['fora'] > 0,
            ],
            [
                'chave' => 'certidoes-quarentena',
                'rotulo' => 'Certidões por e-mail a revisar',
                'quantidade' => $quarentena,
                'detalhe' => $quarentena > 0
                    ? 'PDF de tribunal já pago sem pedido identificado'
                    : 'tudo que chegou casou sozinho',
                'rota' => route('app.admin.certidoes-quarentena.index'),
                'bloqueante' => true,
            ],
            [
                'chave' => 'pendencias',
                'rotulo' => 'Pendências vencidas',
                'quantidade' => $vencidas,
                'detalhe' => $abertas.' aberta(s) no total',
                'rota' => route('app.admin.pendencias.index'),
                'bloqueante' => true,
            ],
            [
                'chave' => 'movimentacao-rotulos',
                'rotulo' => 'Rótulos processuais a classificar',
                'quantidade' => $rotulos,
                // Fail-open: rótulo desconhecido JÁ notifica como relevante. Triar melhora a
                // precisão do alerta, não destrava ninguém — por isso não é bloqueante.
                'detalhe' => $rotulos > 0
                    ? 'já notificam como relevante; triar reduz ruído no alerta'
                    : 'vocabulário todo classificado',
                'rota' => route('app.admin.movimentacao-rotulos.index'),
                'bloqueante' => false,
            ],
        ];
    }

    /** Contagens por chave, para os badges da navegação. @return array<string, int> */
    public function contagens(): array
    {
        return collect($this->filas())->pluck('quantidade', 'chave')->all();
    }

    /** Quantas filas bloqueantes têm item aguardando. */
    public function bloqueantesAbertas(): int
    {
        return count(array_filter($this->filas(), fn ($f) => $f['bloqueante'] && $f['quantidade'] > 0));
    }

    /**
     * Panorama da saúde: fontes de consulta E serviços de plataforma na mesma conta.
     *
     * `publicadas_fora` é o recorte comercial — consulta que o usuário vê no catálogo e não
     * consegue usar. Sem override em `fonte_precos` a fonte é publicada por default, então a
     * contagem parte da origem fora do ar e só exclui quem foi explicitamente despublicado.
     *
     * @return array{problemas: int, fora: int, instaveis: int, publicadas_fora: int}
     */
    private function saudeDasIntegracoes(): array
    {
        $linhas = IntegracaoStatus::aplicarPausaPorEnv(IntegracaoStatus::atuais()->get());
        $comProblema = $linhas->where('status', '!=', IntegracaoStatus::STATUS_OPERACIONAL);

        $doCatalogo = [];
        foreach ((array) config('advocacia.grupos', []) as $grupo) {
            foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
                $doCatalogo[$chave] = true;
            }
        }
        $despublicadas = FontePreco::where('ativo', false)->pluck('chave')->all();

        return [
            'problemas' => $comProblema->count(),
            // `degradado` (instável) continua vendendo, só com aviso — não é bloqueio.
            'fora' => $comProblema->where('status', '!=', IntegracaoStatus::STATUS_DEGRADADO)->count(),
            'instaveis' => $comProblema->where('status', IntegracaoStatus::STATUS_DEGRADADO)->count(),
            'publicadas_fora' => $comProblema
                ->filter(fn ($s) => isset($doCatalogo[$s->chave]) && ! in_array($s->chave, $despublicadas, true))
                ->count(),
        ];
    }
}
