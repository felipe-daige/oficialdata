<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Mesmo envelope processual do motor existente; SCMPP só consulta por número CNJ. */
abstract class TjprScmppProcessosFonteBase extends EsajProcessosFonteBase
{
    protected function tribunal(): string
    {
        return 'tjpr';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Paraná';
    }

    public function provider(): string
    {
        return 'tjpr_scmpp';
    }

    public function slug(): string
    {
        return 'scmpp/tjpr/'.$this->caderno();
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.16'];
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjpr_scmpp.habilitado', false)
            && filled(config('consultas.providers.tjpr_scmpp.id_consultante'))
            && filled(config('consultas.providers.tjpr_scmpp.codigo'))
            && filled(config('consultas.providers.tjpr_scmpp.endpoints.'.$this->grausAtendidos()[0]))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $numero = $this->params($alvo)['processo'] ?? '';

        return strlen($numero) === 20 && substr($numero, 13, 3) === '816';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O SCMPP do TJPR exige o número CNJ; não oferece descoberta por CPF/CNPJ.';
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['origem_sistema', 'ressalva_origem']);
    }
}
