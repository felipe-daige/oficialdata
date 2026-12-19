<template id="ficha-molde">
<div class="t-mat">
    <section class="t-mat-hero">
        <div class="t-mat-miolo">
            <div class="t-mat-cena">
                @include('ficha.partials.maquete-imovel', ['maquete' => $tela['dados']['matricula']['maquete'], 'placaMatricula' => $tela['dados']['matricula']['placa']])
            </div>
@verbatim
            <h1>{{titulo}}</h1>
            <dl class="t-mat-imovel">
                <sc-for list="{{campos}}" as="c"><div><dt>{{c.rotulo}}</dt><dd>{{c.valor}}</dd></div></sc-for>
            </dl>
            <dl class="t-mat-respostas">
                <sc-if value="{{como}}"><div class="{{riscoClasse}}"><dt>Como pode ser vendido</dt><dd>{{como}}</dd></div></sc-if>
                <sc-if value="{{quem}}"><div><dt>Quem pode vender</dt><dd>{{quem}}</dd></div></sc-if>
                <sc-if value="{{divida}}"><div><dt>Dívida na matrícula</dt><dd>{{divida}}</dd></div></sc-if>
                <div class="{{dataClasse}}"><dt>Data do documento</dt><dd>{{data}}</dd><sc-if value="{{venceu}}"><dd class="t-mat-prazo">{{venceu}}</dd></sc-if></div>
            </dl>
        </div>
    </section>
    <div class="t-mat-miolo t-mat-corpo">
        <sc-if value="{{aviso}}">
            <section class="t-mat-aviso"><h2>{{aviso.titulo}}</h2><p>{{aviso.texto}}</p></section>
        </sc-if>
        <section>
            <div class="t-mat-cab"><h2>O que a matrícula não responde</h2>@endverbatim
                        @unless ($publica ?? false)
                            @verbatim<p aria-live="polite">{{vistos}} de {{perguntas.length}} vistos</p>@endverbatim
                        @endunless
@verbatim
</div>
            <ul class="t-mat-passos">
                <sc-for list="{{perguntas}}" as="p">
                    <li>
                        @endverbatim
                        @if ($publica ?? false)
                            @verbatim<div><strong>{{p.texto}}</strong><span>{{p.dica}}</span></div>@endverbatim
                        @else
                            @verbatim<input type="checkbox" id="mat-p{{p.id}}" checked="{{p.visto}}" onchange="{{p.marcar}}">
                        <label for="mat-p{{p.id}}"><strong>{{p.texto}}</strong><span>{{p.dica}}</span></label>
                        <sc-if value="{{p.url}}"><a class="t-mat-acao" href="{{p.url}}" data-relatorio data-titulo="{{p.botao}}">{{p.botao}}</a></sc-if>@endverbatim
                        @endif
@verbatim

                    </li>
                </sc-for>
            </ul>
        </section>
        <section>
            <div class="t-mat-cab"><h2>De dono em dono</h2><sc-if value="{{temAtos}}"><p>Toque numa linha para ler o texto do cartório</p></sc-if></div>
            <ol>
                <sc-for list="{{donos}}" as="d">
                    <li class="{{d.classe}}">
                        <span class="t-mat-ini" aria-hidden="true">{{d.iniciais}}</span>
                        <div>
                            <div class="t-mat-quem">
                                <div><h3>{{d.nome}}</h3><p>{{d.periodo}}</p></div>
                                @endverbatim
                        @unless ($publica ?? false)
                            @verbatim<sc-for list="{{d.links}}" as="l"><a class="t-mat-acao" href="{{l.url}}" aria-label="Ver ficha de {{l.nome}}">Ver ficha<sc-if value="{{d.varios}}"> de {{l.nome}}</sc-if></a></sc-for>@endverbatim
                        @endunless
@verbatim

                            </div>
                            <sc-if value="{{d.valor}}">
                                <p class="t-mat-valor"><span>{{d.rotulo}}</span><sc-if value="{{d.barra}}"><i style="width:{{d.barra}}" aria-hidden="true"></i></sc-if><b>{{d.valor}}</b></p>
                            </sc-if>
                        </div>
                        <sc-if value="{{d.atos.length}}">
                            <ul class="t-mat-atos">
                                <sc-for list="{{d.atos}}" as="a">
                                    <li>
                                        <button type="button" aria-expanded="{{a.aberto}}" onclick="{{a.abrir}}">
                                            <span>{{a.data}}</span><strong>{{a.frase}}</strong>
                                            <sc-if value="{{a.etiqueta}}"><em class="{{a.tom}}">{{a.etiqueta}}</em></sc-if>
                                        </button>
                                        <sc-for list="{{a.papel}}" as="papel">
@endverbatim
                                            @include('ficha.partials.matricula-papel')
@verbatim
                                        </sc-for>
                                    </li>
                                </sc-for>
                            </ul>
                        </sc-if>
                        <sc-for list="{{d.papel}}" as="papel">
@endverbatim
                            @include('ficha.partials.matricula-papel')
@verbatim
                        </sc-for>
                    </li>
                </sc-for>
            </ol>
            <sc-if value="{{mais}}"><button class="t-mat-acao" type="button" onclick="{{todos}}">{{mais}}</button></sc-if>
        </section>
        <p class="t-mat-nota">Leitura automática do documento do cartório. Só a certidão do cartório tem fé pública.</p>
    </div>
</div>
@endverbatim
</template>
