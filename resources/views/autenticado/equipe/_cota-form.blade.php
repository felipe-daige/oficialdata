{{--
    Teto de gasto de um membro — o "repasse" do caixa da conta para uma pessoa.

    UM formulário só, usado na lista de Equipe e na ficha individual: o controle que move
    dinheiro não pode ter duas versões que divergem.

    Variáveis: $membership (AccountMember), $cota (CotaMembroService::resumo), $caixaDaConta (float)

    O caixa continua sendo um só, do dono — nada aqui transfere saldo de verdade. O campo define
    QUANTO daquele caixa esta pessoa pode queimar; o consumo é derivado do ledger, então estorno
    de fonte que falhou devolve cota sozinho.
--}}
<form method="POST" action="{{ route('app.equipe.membros.cota', $membership->id) }}" class="space-y-3">
    @csrf @method('PATCH')

    <div class="flex items-end gap-2 flex-wrap">
        <div>
            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1"
                   for="cota-{{ $membership->id }}">Teto de gasto (R$)</label>
            <input type="number" step="0.01" min="0" id="cota-{{ $membership->id }}" name="cota_reais"
                   value="{{ $cota['teto'] !== null ? number_format($cota['teto'], 2, '.', '') : '' }}"
                   placeholder="{{ number_format(max(0, $caixaDaConta), 2, ',', '.') }}"
                   class="w-32 border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                   data-cota-campo>
        </div>
        <button type="submit" class="px-3 py-2 rounded text-xs font-bold text-white" style="background-color:var(--ui-action)">
            {{ $cota['teto'] === null ? 'Repassar' : 'Atualizar teto' }}
        </button>
        @if($cota['teto'] !== null)
            <button type="submit" name="sem_teto" value="1"
                    class="px-3 py-2 rounded text-xs font-medium bg-white border border-gray-300 text-gray-600 hover:bg-gray-50">
                Remover teto
            </button>
        @endif
    </div>

    <div class="flex items-center gap-1.5 flex-wrap">
        <span class="text-[10px] text-gray-400 uppercase tracking-wide">Somar</span>
        @foreach([50, 100, 200, 500] as $passo)
            <button type="button" data-cota-somar="{{ $passo }}"
                    class="px-2 py-0.5 rounded text-[10px] font-semibold bg-white border border-gray-300 text-gray-600 hover:bg-gray-50">
                +{{ $passo }}
            </button>
        @endforeach
    </div>

    <p class="text-[11px] text-gray-400 leading-relaxed">
        @if($cota['teto'] === null)
            Sem teto: esta pessoa gasta o caixa da conta livremente (R$ {{ number_format(max(0, $caixaDaConta), 2, ',', '.') }} disponíveis hoje).
        @else
            Já consumiu <strong class="text-gray-600">R$ {{ number_format($cota['consumido'], 2, ',', '.') }}</strong>
            desde {{ optional($membership->cota_definida_em)->format('d/m/Y') ?? 'o início' }}.
            O teto não pode ficar abaixo do consumido — reduzir até esse valor zera o disponível.
        @endif
    </p>
</form>
