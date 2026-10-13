<?php

namespace App\Actions\Investigacao;

use App\Models\Cliente;
use App\Models\Participante;
use App\Services\Consultas\NomeOficialNaFicha;
use App\Services\Investigacao\FichaPessoa;
use App\Services\PrivCpfDataService;
use App\Support\Documento;
use App\Support\Uf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edição da ficha de um CPF/CNPJ direto do drawer "Informações" do canvas.
 *
 * 🔴 **Grava SÓ os campos enviados.** Os `PUT /app/cliente/{id}` e `/app/participante/{id}` são
 * substituição da ficha inteira — campo ausente vira `null`, e no cliente isso inclui QSA, CNAEs,
 * capital e regime que a Receita preencheu. Um formulário curto no drawer apagaria tudo isso em
 * silêncio, por isso a edição do canvas não passa por eles.
 *
 * A ficha é do DOCUMENTO na conta: toda linha de `clientes`/`participantes` com ele recebe a
 * edição (a mesma regra do `NomeOficialNaFicha`). Documento sem ficha é recusado — guardar o nó é
 * clique próprio do canvas, e cadastrar por tabela aqui furaria a trava de finalidade LGPD dele.
 */
class EditarFichaDoNo
{
    /** Colunas de contato/endereço que existem nas duas fichas. */
    private const CAMPOS_COMUNS = ['telefone', 'cep', 'endereco', 'numero', 'complemento', 'bairro', 'municipio', 'uf'];

    /** Identidade civil: mora no perfil durável do CPF, que é o parâmetro das fontes de PF. */
    private const CAMPOS_PERFIL_PF = ['birthdate', 'nome_mae', 'uf_nascimento'];

    public function __construct(
        private readonly NomeOficialNaFicha $nomes,
        private readonly PrivCpfDataService $identidadesPf,
        private readonly FichaPessoa $pessoas,
    ) {}

    /**
     * @param  array<string, mixed>  $dados  só as chaves que o usuário enviou
     * @return array{nome: ?string, fichas: int}
     */
    public function execute(int $userId, string $documento, array $dados): array
    {
        $documento = Documento::normalizar($documento);
        $chave = Documento::sqlChave('documento').' = ?';

        /** @var list<Model> $fichas */
        $fichas = [
            ...Cliente::where('user_id', $userId)->whereRaw($chave, [$documento])->get()->all(),
            ...Participante::where('user_id', $userId)->whereRaw($chave, [$documento])->get()->all(),
        ];

        if ($fichas === []) {
            throw ValidationException::withMessages([
                'documento' => 'Guarde este documento no cadastro antes de editar a ficha.',
            ]);
        }

        $pf = strlen($documento) === 11;
        $nome = trim((string) ($dados['nome'] ?? ''));
        $nascimento = null;
        if (array_key_exists('uf_nascimento_origem', $dados) || filled($dados['uf_nascimento'] ?? null)) {
            if (! $pf || ! Uf::valida($dados['uf_nascimento'] ?? null)) {
                throw ValidationException::withMessages(['uf_nascimento' => 'Selecione uma UF de nascimento válida para este CPF.']);
            }
            $uf = Uf::normalizar($dados['uf_nascimento']);
            $origem = $dados['uf_nascimento_origem'] ?? 'manual';
            if (! in_array($origem, ['manual', 'endereco_confirmado'], true)) {
                throw ValidationException::withMessages(['uf_nascimento_origem' => 'Escolha manualmente ou selecione uma UF deduzida dos endereços.']);
            }
            $pistas = $origem === 'endereco_confirmado'
                ? array_values(array_filter($this->pessoas->paraDocumento($userId, $documento)['localizacao'], fn ($local) => $local['uf'] === $uf))
                : [];
            if ($origem === 'endereco_confirmado' && $pistas === []) {
                throw ValidationException::withMessages(['uf_nascimento' => 'Essa UF não está nos endereços atuais. Informe-a manualmente ou escolha outra pista.']);
            }
            $nascimento = ['uf' => $uf, 'origem' => $origem, 'informado_por' => $userId,
                'informado_em' => now()->toIso8601String(), 'enderecos' => $pistas];
            $dados['uf_nascimento'] = $uf;
        }

        DB::transaction(function () use ($fichas, $dados, $nome, $pf, $nascimento): void {
            foreach ($fichas as $ficha) {
                if ($nome !== '') {
                    $this->nomes->definirManual($ficha, $nome);
                }

                // PF: o fantasia do participante espelha o nome (feito acima). Nome fantasia é de PJ.
                if (! $pf && array_key_exists('nome_fantasia', $dados)) {
                    $ficha->nome_fantasia = $dados['nome_fantasia'];
                }

                foreach (self::CAMPOS_COMUNS as $campo) {
                    if (array_key_exists($campo, $dados)) {
                        $ficha->{$campo} = $this->valor($campo, $dados[$campo]);
                    }
                }

                // Participante não tem coluna de e-mail.
                if ($ficha instanceof Cliente && array_key_exists('email', $dados)) {
                    $ficha->email = $dados['email'];
                }

                if ($nascimento !== null) {
                    $ref = $ficha->origem_ref ?? [];
                    $ref['identidade']['uf_nascimento'] = $nascimento;
                    $ficha->origem_ref = $ref;
                }

                $ficha->save();
            }
        });

        if ($pf) {
            $perfil = array_filter(
                array_intersect_key($dados, array_flip(self::CAMPOS_PERFIL_PF)),
                fn ($valor) => trim((string) $valor) !== '',
            );

            if ($nome !== '') {
                $perfil['nome'] = $nome;
            }

            if ($perfil !== []) {
                $this->identidadesPf->lembrarIdentidade($documento, $perfil);
            }
        }

        $primeira = $fichas[0]->fresh();

        return [
            'nome' => $primeira instanceof Participante
                ? $primeira->razao_social
                : ($pf ? ($primeira->nome ?: $primeira->razao_social) : ($primeira->razao_social ?: $primeira->nome)),
            'fichas' => count($fichas),
        ];
    }

    private function valor(string $campo, mixed $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        return match ($campo) {
            'cep' => preg_replace('/\D/', '', $valor) ?: null,
            'uf' => strtoupper($valor),
            default => $valor,
        };
    }
}
