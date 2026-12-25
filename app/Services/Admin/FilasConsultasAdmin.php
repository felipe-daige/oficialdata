<?php

namespace App\Services\Admin;

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Models\ConsultaPendencia;
use App\Services\Consultas\Inbox\CertidaoPdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class FilasConsultasAdmin
{
    public const PENDURADAS = 'pendencias-fontes';

    public const CERTIDOES = 'certidoes-quarentena';

    public function quantidades(): array
    {
        return [
            self::PENDURADAS => ConsultaPendencia::aguardando()->count(),
            self::CERTIDOES => CertidaoEmailQuarentena::acionaveis()->count(),
        ];
    }

    public function penduradas(): Collection
    {
        return ConsultaPendencia::aguardando()->with('user')
            ->orderBy('proximo_reteste_em')->orderBy('id')->limit(20)->get();
    }

    public function certidoes(int $limite = 100, bool $historico = true): array
    {
        // A FILA é só o acionável: e-mail com PDF para conferir e casar. O resto abaixo.
        $pendentes = CertidaoEmailQuarentena::acionaveis()
            ->orderByDesc('recebido_em')->limit($limite)->get();

        return [
            'pendentes' => $pendentes,
            // Identidade LIDA do PDF (titular + código de validação). Sem isto a fila é ilegível:
            // o assunto do CJF é o mesmo em todas as linhas e o remetente também, então o operador
            // tinha de BAIXAR cada anexo para saber de quem era. A leitura é barata e a fila é
            // pequena por construção (tela que deve viver vazia).
            'identidades' => $pendentes->mapWithKeys(function (CertidaoEmailQuarentena $i) {
                $leitura = $this->lerAnexo($i);

                return [$i->id => [
                    'titular' => $leitura?->titular() ?: '',
                    'codigo' => $leitura?->codigoValidacao() ?: '',
                    'classe' => $leitura?->classe(),
                ]];
            }),
            // Legado: linhas gravadas antes da regra "sem anexo não vira fila". Ficam colapsadas,
            // sem badge, com descarte em massa — não é trabalho, é limpeza.
            'semAnexo' => ! $historico ? collect() : CertidaoEmailQuarentena::semAnexoEmAberto()
                ->orderByDesc('recebido_em')->limit(200)->get(),
            'resolvidos' => ! $historico ? collect() : CertidaoEmailQuarentena::whereNotNull('resolvido_em')
                ->orderByDesc('resolvido_em')->limit(30)->get(),
            // Pedidos abertos entrega=email que o operador pode casar manualmente, JÁ FILTRADOS
            // pelo que cada PDF pode fechar (`compativeisCom`). Oferecer a lista inteira convidava a
            // fechar um pedido de outro órgão com o documento errado.
            'pedidosPorItem' => $pendentes->mapWithKeys(fn (CertidaoEmailQuarentena $i) => [
                $i->id => CertidaoPedido::compativeisCom($i->tipoProvavel())
                    ->orderByDesc('solicitado_em')->limit(200)
                    ->get(['id', 'tipo', 'alvo_documento', 'user_id', 'solicitado_em']),
            ]),
            'motivos' => [
                CertidaoEmailQuarentena::MOTIVO_REMETENTE => 'Remetente não permitido',
                CertidaoEmailQuarentena::MOTIVO_SEM_MATCH => 'Sem pedido correspondente',
                CertidaoEmailQuarentena::MOTIVO_AMBIGUO => 'Múltiplos pedidos possíveis',
                CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO => 'Sem PDF anexo',
                CertidaoEmailQuarentena::MOTIVO_DUPLICATA => 'Cópia de certidão já entregue',
            ],
        ];
    }

    /** Lê o PDF anexo, ou null quando o ponteiro não tem arquivo (comprovante movido/expirado). */
    private function lerAnexo(CertidaoEmailQuarentena $item): ?CertidaoPdf
    {
        if ($item->anexo_path === null || ! Storage::disk('local')->exists($item->anexo_path)) {
            return null;
        }

        return CertidaoPdf::de((string) Storage::disk('local')->get($item->anexo_path));
    }
}
