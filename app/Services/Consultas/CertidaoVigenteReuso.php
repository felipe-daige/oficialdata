<?php

namespace App\Services\Consultas;

use App\Models\Certidao;
use App\Services\Consultas\Contracts\Fonte;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Entrega a certidão VIGENTE que o usuário já tem, em vez de emitir outra igual.
 *
 * 🔴 **Existe por causa do relógio, não do dinheiro.** A CND Federal por robô próprio leva 155–386 s
 * para emitir: renderizar uma SPA Angular e vencer um hCaptcha probabilístico não sai por menos.
 * Mas a certidão vale **180 dias** — quando o usuário já tem uma válida no acervo, reemitir é gastar
 * minutos de espera dele para produzir um documento que ele já tinha em mãos. É como a InfoSimples
 * responde em segundos numa fonte onde ela bate exatamente na mesma parede que nós: na maioria das
 * vezes ela não emite nada.
 *
 * 🔴 **O reuso COBRA, e isso é decisão de produto tomada em 2026-09-04.** O cliente comprou "uma CND
 * Federal" e recebe uma CND Federal válida, com código de autenticidade verificável no site da
 * Receita — o mesmo documento que a emissão nova entregaria, porque a 2ª via É a mesma certidão.
 * Não cobrar exigiria estorno parcial no lote avulso (que cobra adiantado) e transformaria a
 * pergunta "o que você comprou" em "por qual caminho isso saiu", que é justamente o que o
 * `CaminhoDiretoResolver` existe para o cliente não precisar saber.
 *
 * 🔴 **A busca cruza as DUAS chaves do mesmo produto.** `certidoes.tipo` guarda a chave de quem
 * EXECUTOU (`cnd_federal` pelo provedor, `cnd_federal_direta` pelo robô), e o produto é um só. Sem
 * cruzar, uma certidão emitida pelo robô ficaria invisível para a consulta seguinte que caísse no
 * provedor, e vice-versa — o reuso funcionaria só metade das vezes, sem sintoma nenhum.
 *
 * ⚠️ **Nunca reaproveita certidão de outro usuário.** A CND é documento público sobre o alvo, mas o
 * acervo é da conta: `arquivo_path` mora em `arquivos/{user_id}/`, conta na cota daquele cliente e
 * aparece em Meus Arquivos dele. Servir o arquivo de um para outro misturaria acervos.
 *
 * ⚠️ **Arquiva uma CÓPIA, não repassa o ponteiro.** Dois `consulta_resultados` apontando para o
 * mesmo arquivo se acoplam: apagar o de uma consulta cega a outra. Um PDF de CND tem ~78 KB — a
 * cópia é mais barata que o acoplamento.
 */
class CertidaoVigenteReuso
{
    /**
     * A certidão vigente do acervo, como bloco normalizado pronto para persistir — ou `null` para
     * "siga e consulte de verdade".
     *
     * O `null` é o caminho normal e silencioso: fonte fora da lista, sem certidão, validade curta
     * demais ou arquivo sumido. Nada aqui pode impedir uma consulta de acontecer.
     *
     * @return array<string, mixed>|null
     */
    public function bloco(
        Fonte $fonte,
        string $documento,
        int $userId,
        string $alvoTipo,
        ComprovanteArquivador $arquivador,
    ): ?array {
        $familia = $this->familiaDe($fonte->chave());

        if ($familia === null) {
            return null;
        }

        $documento = Documento::normalizar($documento) ?? '';

        if ($documento === '') {
            return null;
        }

        // 🔴 A margem existe porque certidão vencendo não serve ao que o cliente vai fazer com ela.
        // Uma CND com 5 dias de validade é recusada em habilitação de licitação e em fechamento de
        // contrato — entregá-la seria cumprir o pedido na letra e falhar no propósito. Abaixo da
        // margem, emite-se de novo.
        $minimo = now()->addDays((int) $familia['margem_dias'])->startOfDay();

        $certidao = Certidao::query()
            ->where('user_id', $userId)
            ->where('alvo_tipo', $alvoTipo)
            ->where('alvo_documento', $documento)
            ->whereIn('tipo', $familia['chaves'])
            ->whereNotNull('arquivo_path')
            ->whereNotNull('valida_ate')
            ->where('valida_ate', '>=', $minimo)
            ->orderByDesc('valida_ate')
            ->first();

        if ($certidao === null) {
            return null;
        }

        // 🔴 O ponteiro pode existir sem o arquivo: o cliente apaga em Meus Arquivos, a cota é
        // limpa, um wipe passou. Reaproveitar às cegas devolveria uma consulta "concluída" com link
        // morto — pior que emitir de novo, porque não dá para distinguir de entrega boa.
        if (! Storage::disk('local')->exists((string) $certidao->arquivo_path)) {
            return null;
        }

        $bytes = Storage::disk('local')->get((string) $certidao->arquivo_path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $arquivo = $arquivador->arquivarBytes(
            $bytes,
            $userId,
            'pdf',
            $fonte->chave(),
            ComprovanteArquivador::tamanhoMaximoDe($fonte->chave()),
        );

        // Sem cópia arquivada não há entrega: seguir daqui gravaria uma consulta de sucesso sem
        // documento. Emitir de novo é o desfecho honesto.
        if (($arquivo['path'] ?? null) === null) {
            Log::warning('reuso de certidão vigente abortado: cópia não foi arquivada', [
                'fonte' => $fonte->chave(),
                'certidao_id' => $certidao->id,
            ]);

            return null;
        }

        return [
            $fonte->chave() => array_filter([
                'status' => $certidao->status,
                'certidao_codigo' => $certidao->certidao_codigo,
                'emissao_data' => $certidao->emitida_em?->format('d/m/Y'),
                'data_validade' => $certidao->valida_ate?->format('d/m/Y'),
                // 🔴 A trilha diz que NÃO houve chamada à origem. Sem isto, uma auditoria de custo
                // veria N consultas e nenhuma cobrança do provedor e leria como cobrança perdida.
                'via' => 'acervo',
                'reaproveitada_de' => $certidao->id,
                'mensagem' => 'Certidão válida já emitida para este alvo, entregue do seu acervo.',
                'comprovante_arquivo' => $arquivo['path'],
                'consultado_em' => now()->toIso8601String(),
            ], fn ($v) => $v !== null && $v !== ''),
            'consultas_realizadas' => [$fonte->chave()],
        ];
    }

    /**
     * A família de chaves do mesmo PRODUTO, se esta fonte participa do reuso.
     *
     * @return array{chaves: array<int, string>, margem_dias: int}|null
     */
    private function familiaDe(string $chave): ?array
    {
        foreach ((array) config('consultas.reaproveitar_vigente', []) as $familia) {
            $chaves = array_values(array_filter((array) ($familia['chaves'] ?? []), 'is_string'));

            if (in_array($chave, $chaves, true)) {
                if (($territorial = $this->territorial($chaves)) !== null) {
                    Log::warning('reuso de certidão recusado: fonte muda por território', [
                        'fonte' => $territorial,
                    ]);

                    return null;
                }

                return ['chaves' => $chaves, 'margem_dias' => (int) ($familia['margem_dias'] ?? 30)];
            }
        }

        return null;
    }

    /**
     * 🔴 A busca do reuso é usuário + documento + tipo. Só serve para documento NACIONAL: uma chave
     * que cobre vários territórios (CND estadual unificada, UF por parâmetro; municipal por cidade)
     * devolveria a certidão de outro estado ou cidade. Foi o defeito da trava da pesquisa prévia
     * (07/12/2026, caso Caio): a 1ª UF barrava as outras porque a chave não tinha a UF.
     *
     * @param  array<int, string>  $chaves
     * @return string|null a primeira chave que não pode entrar no reuso
     */
    private function territorial(array $chaves): ?string
    {
        $territoriais = ['uf', 'municipio', 'cidade', 'comarca', 'cartorio', 'matricula'];

        foreach ($chaves as $chave) {
            $requisitos = (array) config('advocacia.requisitos_alvo.'.$chave, []);

            // Sem esfera mapeada é chave de EXECUÇÃO (ex.: `cnd_federal_direta`, o robô da CND
            // Federal): quem diz a abrangência é o produto, que está na mesma família.
            $esfera = \App\Support\EsferaFonte::de($chave);

            if (($esfera !== null && $esfera !== 'federal') || array_intersect($requisitos, $territoriais) !== []) {
                return $chave;
            }
        }

        return null;
    }
}
