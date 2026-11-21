<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma alteração cadastral observada no processo entre duas varreduras.
 *
 * A fonte devolve só o estado ATUAL: quando o feito muda de vara, troca de juiz ou o valor da
 * execução é retificado, o `UPDATE` sobrescreve o campo e apaga a evidência de que houve mudança.
 * Esta trilha é o que torna a linha do tempo capaz de mostrar fato processual que nenhuma
 * movimentação narra — o e-SAJ redistribui sem publicar movimento correspondente.
 *
 * Spec: docs/produtos/monitoramento-processos/linha-do-tempo.md
 */
class ProcessoAlteracao extends Model
{
    use HasFactory;

    protected $table = 'processo_alteracoes';

    /**
     * Campos de `processos` que geram trilha, com o rótulo de exibição.
     *
     * Deliberadamente CURTA. Ficam de fora: `extras` (cresce a cada petição juntada — viraria
     * ruído diário), `ultima_vez_visto_em` e afins (metadado nosso, não fato do processo) e
     * `numero_formatado`/`tribunal` (derivados do número, que é a chave e não muda).
     */
    public const ROTULOS = [
        'classe' => 'Classe processual',
        'assunto' => 'Assunto',
        'foro' => 'Foro',
        'vara' => 'Vara',
        'juiz' => 'Juiz',
        'valor_acao' => 'Valor da ação',
        'polos' => 'Partes',
    ];

    /**
     * Campos cuja mudança acorda o usuário na hora, contra os que esperam o digest.
     *
     * `foro` e `vara` são competência: mudou onde o processo tramita, e é ali que se peticiona e
     * se conta prazo — errar isso custa ato praticado no juízo errado. Os demais (juiz, classe,
     * assunto, valor, partes) são relevantes e não urgentes: entram no resumo do dia.
     *
     * Não é lista de "importante × sem importância". É lista de "o advogado precisa saber HOJE".
     */
    public const CAMPOS_URGENTES = ['foro', 'vara'];

    protected $fillable = ['processo_id', 'campo', 'de', 'para', 'detectada_em', 'notificada_em'];

    protected $casts = [
        'detectada_em' => 'datetime',
        'notificada_em' => 'datetime',
    ];

    /** Severidade do alerta que esta alteração merece. */
    public function severidade(): string
    {
        return in_array($this->campo, self::CAMPOS_URGENTES, true) ? 'alta' : 'baixa';
    }

    /** Frase pronta da mudança: `Vara: 1ª Cível → 3ª Cível`. */
    public function resumo(): string
    {
        $par = $this->exibicao();

        return $this->rotulo().': '.$par['de'].' → '.$par['para'];
    }

    /**
     * O par de/para reduzido ao que REALMENTE mudou.
     *
     * `polos` guarda os dois lados inteiros (`reqdo: … · reqte: …`), e quando só um papel muda o
     * usuário recebe duas paredes de texto quase idênticas para comparar no olho — a tela ainda
     * corta em 120 caracteres, e a diferença costuma cair depois do corte. Aqui o campo é aberto
     * por papel e só os papéis divergentes sobrevivem.
     *
     * Qualquer outro campo passa direto: `Vara: 1ª Cível → 3ª Cível` já é a menor forma possível.
     *
     * @return array{de:string,para:string}
     */
    public function exibicao(): array
    {
        $inteiro = ['de' => $this->formatar($this->de), 'para' => $this->formatar($this->para)];

        if ($this->campo !== 'polos') {
            return $inteiro;
        }

        $de = $this->porPapel($this->de);
        $para = $this->porPapel($this->para);

        // Lado que não se deixou abrir (texto sem `papel: valor`) ⇒ devolve os dois inteiros. Um
        // diff parcial calculado sobre metade do dado seria pior que o texto cru: esconderia
        // mudança em vez de destacá-la.
        if ($de === [] || $para === []) {
            return $inteiro;
        }

        // Rótulos substituídos (ativo/passivo → embargante/embargado) não provam que
        // alguém saiu. Sem correspondência segura entre os papéis, preservar os dois
        // retratos: preencher as chaves antigas com `—` inventaria partes removidas.
        if (array_diff_key($de, $para) !== [] && array_diff_key($para, $de) !== []) {
            return $inteiro;
        }

        $mudados = array_keys(array_filter(
            $de + $para,
            fn ($_, string $papel) => ($de[$papel] ?? null) !== ($para[$papel] ?? null),
            ARRAY_FILTER_USE_BOTH,
        ));

        return $mudados === [] ? $inteiro : [
            'de' => $this->recompor($de, $mudados),
            'para' => $this->recompor($para, $mudados),
        ];
    }

    /**
     * `reqdo: Fulano · reqte: Beltrano` → `['reqdo' => 'Fulano', 'reqte' => 'Beltrano']`.
     *
     * Formato escrito por `PersistenciaProcessos::valorComparavel()`; pedaço sem `papel:` é
     * descartado, porque sem papel não há como casar os dois lados.
     *
     * @return array<string,string>
     */
    private function porPapel(?string $valor): array
    {
        $mapa = [];

        foreach (explode(' · ', (string) $valor) as $pedaco) {
            [$papel, $texto] = array_pad(explode(': ', trim($pedaco), 2), 2, null);

            if ($texto !== null && trim((string) $papel) !== '') {
                $mapa[trim((string) $papel)] = trim($texto);
            }
        }

        return $mapa;
    }

    /**
     * @param  array<string,string>  $mapa
     * @param  list<string>  $papeis
     */
    private function recompor(array $mapa, array $papeis): string
    {
        // Papel ausente de um dos lados vira `—`, o mesmo vazio de `formatar()`: parte que entrou
        // ou saiu é justamente o caso que o diff por papel existe para tornar legível.
        return implode(' · ', array_map(
            fn (string $papel) => $papel.': '.($mapa[$papel] ?? '—'),
            $papeis,
        ));
    }

    public function processo(): BelongsTo
    {
        return $this->belongsTo(Processo::class);
    }

    public function rotulo(): string
    {
        return self::ROTULOS[$this->campo] ?? ucfirst(str_replace('_', ' ', $this->campo));
    }

    /** Valor legível: dinheiro sai formatado em R$, o resto vai como veio. */
    public function formatar(?string $valor): string
    {
        if ($valor === null || trim($valor) === '') {
            return '—';
        }

        if ($this->campo === 'valor_acao' && is_numeric($valor)) {
            return 'R$ '.number_format((float) $valor, 2, ',', '.');
        }

        return $valor;
    }
}
