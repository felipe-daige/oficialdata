import { readFileSync } from "node:fs";

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html) {
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/{{ .*NomePlano.* }}/, "Comercial")
        .replace(/<x-franquia-consumo .*\/>/, `
            <svg class="studioMeter" viewBox="0 0 32 32"><circle cx="16" cy="16" r="13"/></svg>
            <span class="studioQuota">
                <span>Consultas</span><span class="studioAmount"><b>105</b> de 175</span>
                <span class="studioTrack"><span style="width:60%"></span></span>
            </span>
            <span class="studioQuota">
                <span>Cartório sem taxa</span><span class="studioAmount"><b>3</b> de 8</span>
                <span class="studioTrack"><span style="width:37.5%"></span></span>
            </span>
            <span class="studioHint"><svg aria-hidden="true"></svg>Disponíveis até meia-noite</span>
            <span class="studioQuota" title="Consultas especiais">
                <span>Especiais</span><span class="studioAmount"><b>120</b> de 150</span>
                <span class="studioTrack"><span style="width:80%"></span></span>
            </span>
            <span class="studioHint"><svg aria-hidden="true"></svg>Renovação mensal</span>`);
    return html.replace("<x-estudio.sidebar />", sidebar)
        .replace("<x-estudio.header />", view("header").replace(/{{ .*? }}/g, ""));
}
