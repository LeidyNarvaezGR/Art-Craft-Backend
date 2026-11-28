
<div id="artcraft-chatbot">

    <!-- BOTON FLOTANTE -->
    <button id="chatbot-abrir"
            type="button"
            aria-label="Abrir asistente ART CRAFT"
            aria-expanded="false">

        <svg width="32" height="32"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.7"
             stroke-linecap="round"
             stroke-linejoin="round">

            <path d="M14 9a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v10l4-4h6a2 2 0 0 0 2-2z"/>
            <path d="M18 11l4 4V5a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2"/>

        </svg>

    </button>

    <!-- VENTANA DEL CHATBOT -->
    <div id="chatbot-ventana"
         style="display: none;"
         role="region"
         aria-label="Asistente ART CRAFT">

        <!-- ENCABEZADO -->
        <div class="chatbot-encabezado">

            <div class="chatbot-avatar">
                <i class="fa-regular fa-comments"></i>
            </div>

            <div class="chatbot-identidad">
                <strong>Asistente ART CRAFT</strong>

                <span class="chatbot-estado">
                    <span class="chatbot-punto"></span>
                    Asistente virtual
                </span>
            </div>

            <button id="chatbot-cerrar"
                    type="button"
                    aria-label="Cerrar chatbot">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <!-- MENSAJES -->
        <div id="chatbot-mensajes"
             role="log"
             aria-live="polite">

            <div class="chatbot-fecha">
                Bienvenido a ART CRAFT
            </div>

            <div class="chatbot-bot chatbot-bienvenida">

                <p>¡Hola! 👋 Soy tu asistente virtual de <strong>ART CRAFT.</strong></p>

                <p>Estoy aquí para ayudarte a descubrir nuestras artesanías y resolver tus dudas.</p>

                <p>¿En qué puedo ayudarte hoy?</p>

            </div>

        </div>

        <!-- PREGUNTAS RAPIDAS -->
        <div class="chatbot-sugerencias">

            <button type="button"
                    data-pregunta="¿Qué productos tienen disponibles?">
                <i class="fa-solid fa-basket-shopping"></i>
                Ver productos
            </button>

            <button type="button"
                    data-pregunta="¿Qué categorías de artesanías tienen?">
                <i class="fa-solid fa-layer-group"></i>
                Categorías
            </button>

            <button type="button"
                    data-pregunta="¿Cuáles son los precios de sus productos?">
                <i class="fa-solid fa-tag"></i>
                Precios
            </button>

        </div>

        <!-- FORMULARIO -->
        <form id="chatbot-formulario">

            <input type="text"
                   id="chatbot-texto"
                   placeholder="Escribe tu mensaje..."
                   aria-label="Escribe tu mensaje"
                   autocomplete="off"
                   maxlength="1000"
                   required>

            <button type="submit"
                    aria-label="Enviar mensaje">

                <i class="fa-solid fa-paper-plane"></i>

            </button>

        </form>

        <div class="chatbot-pie">
            ART CRAFT · Asistente inteligente
        </div>

    </div>

</div>

<style>

    #artcraft-chatbot {
        --chat-cafe: #51372a;
        --chat-terracota: #8c1d0d;
        --chat-beige: #eadbc4;
        --chat-crema: #fcf7ef;

        position: fixed !important;
        bottom: 24px !important;
        left: 24px !important;
        right: auto !important;
        top: auto !important;
        z-index: 2147483000 !important;
        width: auto !important;
        height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        font-family: Arial, sans-serif;
    }

    #artcraft-chatbot * {
        box-sizing: border-box;
    }

    /* BOTON FLOTANTE */

    #chatbot-abrir {
        width: 68px;
        height: 68px;
        background: var(--chat-cafe);
        color: var(--chat-beige);
        border: 2px solid #d7bfa2;
        border-radius: 50%;
        box-shadow: 0 6px 22px rgba(81, 55, 42, .30);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        padding: 0;
        transition: transform .25s, background .25s;
    }

    #chatbot-abrir:hover {
        transform: translateY(-4px);
        background: var(--chat-terracota);
    }

    /* VENTANA */

    #chatbot-ventana {
        width: min(370px, calc(100vw - 48px));
        height: min(540px, calc(100vh - 48px));
        height: min(540px, calc(100dvh - 48px));
        background: var(--chat-crema);
        border: 1px solid #dbc6ad;
        border-radius: 23px;
        box-shadow: 0 12px 45px rgba(81, 55, 42, .25);
        overflow: hidden;
        flex-direction: column;
        animation: chatbot-aparecer .25s ease;
    }

    @keyframes chatbot-aparecer {
        from {
            opacity: 0;
            transform: translateY(15px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* ENCABEZADO */

    #artcraft-chatbot .chatbot-encabezado {
        background: var(--chat-cafe);
        color: white;
        padding: 17px;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    #artcraft-chatbot .chatbot-avatar {
        width: 46px;
        height: 46px;
        flex-shrink: 0;
        border-radius: 50%;
        background: var(--chat-beige);
        color: var(--chat-cafe);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
    }

    #artcraft-chatbot .chatbot-identidad {
        flex: 1;
        min-width: 0;
    }

    #artcraft-chatbot .chatbot-identidad strong {
        display: block;
        font-size: 15px;
        margin-bottom: 6px;
    }

    #artcraft-chatbot .chatbot-estado {
        display: flex;
        align-items: center;
        gap: 6px;
        color: #eadbc4;
        font-size: 11px;
    }

    #artcraft-chatbot .chatbot-punto {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #9ec6a3;
    }

    #chatbot-cerrar {
        background: transparent;
        color: #eadbc4;
        border: none;
        width: 30px;
        height: 30px;
        font-size: 19px;
        cursor: pointer;
        border-radius: 50%;
    }

    #chatbot-cerrar:hover {
        background: rgba(255, 255, 255, .15);
    }

    /* AREA DE MENSAJES */

    #chatbot-mensajes {
        flex: 1;
        min-height: 0;
        padding: 17px 14px;
        overflow-y: auto;
        background: var(--chat-crema);
        scrollbar-width: thin;
        scrollbar-color: #c7a88b transparent;
    }

    #artcraft-chatbot .chatbot-fecha {
        text-align: center;
        font-size: 11px;
        color: #927966;
        margin-bottom: 10px;
    }

    #artcraft-chatbot .chatbot-bot,
    #artcraft-chatbot .chatbot-usuario {
        padding: 13px 15px;
        margin-bottom: 13px;
        max-width: 92%;
        font-size: 13px;
        line-height: 1.6;
        overflow-wrap: anywhere;
        white-space: pre-wrap;
        text-align: left;
    }

    #artcraft-chatbot .chatbot-bot {
        background: #ffffff;
        color: var(--chat-cafe);
        border: 1px solid #eee2d3;
        border-radius: 4px 17px 17px 17px;
        box-shadow: 0 2px 6px rgba(81, 55, 42, .04);
    }

    #artcraft-chatbot .chatbot-usuario {
        background: var(--chat-terracota);
        color: #ffffff;
        margin-left: auto;
        border-radius: 17px 4px 17px 17px;
        width: fit-content;
    }

    #artcraft-chatbot .chatbot-bot strong {
        font-weight: 700;
    }

    /* MENSAJE DE BIENVENIDA */

    #artcraft-chatbot .chatbot-bienvenida {
        white-space: normal;
        text-align: left;
        font-size: 14px;
        line-height: 1.5;
        padding: 12px 14px;
        max-width: 95%;
    }

    #artcraft-chatbot .chatbot-bienvenida p {
        margin: 0 0 8px 0;
        padding: 0;
        text-align: left;
    }

    #artcraft-chatbot .chatbot-bienvenida p:last-child {
        margin-bottom: 0;
    }

    /* TABLAS DE RESPUESTAS */

    #artcraft-chatbot .chatbot-tabla-contenedor {
        overflow-x: auto;
        margin: 8px 0;
    }

    #artcraft-chatbot .chatbot-tabla {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
        white-space: normal;
    }

    #artcraft-chatbot .chatbot-tabla th {
        background: var(--chat-beige);
        color: var(--chat-cafe);
        text-align: left;
    }

    #artcraft-chatbot .chatbot-tabla th,
    #artcraft-chatbot .chatbot-tabla td {
        padding: 7px;
        border: 1px solid #e5d5c2;
    }

    /* PREGUNTAS RAPIDAS */

    #artcraft-chatbot .chatbot-sugerencias {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        padding: 10px 13px;
        background: var(--chat-crema);
        border-top: 1px solid #eee2d3;
    }

    #artcraft-chatbot .chatbot-sugerencias button {
        border: 1px solid #d8c1a7;
        border-radius: 20px;
        background: transparent;
        color: var(--chat-cafe);
        padding: 7px 10px;
        font-size: 11px;
        cursor: pointer;
        transition: .2s;
    }

    #artcraft-chatbot .chatbot-sugerencias button:hover {
        background: var(--chat-beige);
        border-color: var(--chat-cafe);
    }

    #artcraft-chatbot .chatbot-sugerencias i {
        margin-right: 3px;
    }

    /* FORMULARIO */

    #chatbot-formulario {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 4px 12px;
        padding: 6px;
        background: white;
        border: 1px solid #dbc6ad;
        border-radius: 30px;
    }

    #chatbot-texto {
        flex: 1;
        min-width: 0;
        padding: 10px;
        border: none;
        outline: none;
        background: transparent;
        color: var(--chat-cafe);
        font-size: 13px;
        box-shadow: none;
    }

    #chatbot-texto::placeholder {
        color: #a28d7b;
    }

    #chatbot-formulario:focus-within {
        border-color: var(--chat-cafe);
    }

    #chatbot-formulario button {
        width: 39px;
        height: 39px;
        flex-shrink: 0;
        background: var(--chat-terracota);
        color: white;
        border: none;
        border-radius: 50%;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: .2s;
    }

    #chatbot-formulario button:hover {
        background: var(--chat-cafe);
    }

    #artcraft-chatbot button:disabled {
        opacity: .5;
        cursor: not-allowed;
    }

    /* PIE DEL CHATBOT */

    #artcraft-chatbot .chatbot-pie {
        text-align: center;
        padding: 9px 5px 12px;
        font-size: 10px;
        color: #927966;
    }

    /* ANIMACION ESCRIBIENDO */

    #artcraft-chatbot .chatbot-escribiendo {
        display: flex;
        align-items: center;
        gap: 5px;
        width: fit-content;
        min-height: 42px;
    }

    #artcraft-chatbot .chatbot-escribiendo span {
        width: 7px;
        height: 7px;
        background: #b89a80;
        border-radius: 50%;
        animation: chatbot-puntos 1.2s infinite;
    }

    #artcraft-chatbot .chatbot-escribiendo span:nth-child(2) {
        animation-delay: .15s;
    }

    #artcraft-chatbot .chatbot-escribiendo span:nth-child(3) {
        animation-delay: .30s;
    }

    @keyframes chatbot-puntos {

        0%, 60%, 100% {
            transform: translateY(0);
            opacity: .5;
        }

        30% {
            transform: translateY(-5px);
            opacity: 1;
        }

    }

    /* CELULARES */

    @media (max-width: 480px) {

        #artcraft-chatbot {
            bottom: 15px !important;
            left: 15px !important;
        }

        #chatbot-ventana {
            width: calc(100vw - 30px);
            height: min(540px, calc(100vh - 30px));
            height: min(540px, calc(100dvh - 30px));
        }

        #chatbot-abrir {
            width: 60px;
            height: 60px;
        }

    }

    @media (prefers-reduced-motion: reduce) {

        #artcraft-chatbot *,
        #artcraft-chatbot *::before,
        #artcraft-chatbot *::after {
            animation: none !important;
            transition: none !important;
        }

    }

</style>

<script>

function iniciarChatbotArtcraft() {

    const chatbot = document.getElementById('artcraft-chatbot');
    const abrir = document.getElementById('chatbot-abrir');
    const cerrar = document.getElementById('chatbot-cerrar');
    const ventana = document.getElementById('chatbot-ventana');
    const formulario = document.getElementById('chatbot-formulario');
    const entrada = document.getElementById('chatbot-texto');
    const mensajes = document.getElementById('chatbot-mensajes');

    if (!chatbot || !abrir || !cerrar || !ventana ||
        !formulario || !entrada || !mensajes) {
        return;
    }

    if (chatbot.dataset.iniciado === 'true') return;

    chatbot.dataset.iniciado = 'true';

    const botonEnviar = formulario.querySelector('button');
    const sugerencias = chatbot.querySelectorAll('[data-pregunta]');

    let procesando = false;

    // HISTORIAL DE CONVERSACION

    let historial = [];

    // MOVER CHATBOT AL BODY

    if (chatbot.parentElement !== document.body) {
        document.body.appendChild(chatbot);
    }

    // ABRIR CHATBOT

    abrir.addEventListener('click', function () {

        ventana.style.display = 'flex';
        abrir.style.display = 'none';
        abrir.setAttribute('aria-expanded', 'true');

        mensajes.scrollTop = mensajes.scrollHeight;

        if (!procesando) entrada.focus();

    });

    // CERRAR CHATBOT

    function cerrarChatbot() {

        ventana.style.display = 'none';
        abrir.style.display = 'flex';
        abrir.setAttribute('aria-expanded', 'false');
        abrir.focus();

    }

    cerrar.addEventListener('click', cerrarChatbot);

    chatbot.addEventListener('keydown', function (e) {

        if (e.key === 'Escape' &&
            ventana.style.display === 'flex') {

            cerrarChatbot();

        }

    });

    // FORMATEAR NEGRITAS DE FORMA SEGURA

    function agregarTextoFormateado(elemento, texto) {

        const partes = String(texto).split(/(\*\*[^*]+\*\*)/g);

        partes.forEach(function (parte) {

            if (parte.startsWith('**') &&
                parte.endsWith('**')) {

                const negrita = document.createElement('strong');

                negrita.textContent = parte.slice(2, -2);

                elemento.appendChild(negrita);

            } else {

                elemento.appendChild(
                    document.createTextNode(parte)
                );

            }

        });

    }

    // FORMATEAR RESPUESTAS Y TABLAS

    function formatearRespuesta(elemento, texto) {

        elemento.replaceChildren();

        const lineas = String(texto)
            .replace(/\r\n/g, '\n')
            .split('\n');

        function obtenerCeldas(linea) {

            return linea.trim()
                .replace(/^\|/, '')
                .replace(/\|$/, '')
                .split('|')
                .map(celda => celda.trim());

        }

        function esSeparador(linea) {

            if (!linea || !linea.includes('|')) {
                return false;
            }

            return obtenerCeldas(linea).every(
                celda => /^:?-{3,}:?$/.test(celda)
            );

        }

        for (let i = 0; i < lineas.length; i++) {

            const linea = lineas[i];

            // DETECTAR TABLAS MARKDOWN

            if (linea.includes('|') &&
                esSeparador(lineas[i + 1])) {

                const contenedor = document.createElement('div');

                contenedor.className = 'chatbot-tabla-contenedor';

                const tabla = document.createElement('table');

                tabla.className = 'chatbot-tabla';

                const encabezado = tabla.createTHead();

                const filaEncabezado = encabezado.insertRow();

                obtenerCeldas(linea).forEach(function (celda) {

                    const th = document.createElement('th');

                    agregarTextoFormateado(th, celda);

                    filaEncabezado.appendChild(th);

                });

                const cuerpo = tabla.createTBody();

                i += 2;

                while (i < lineas.length &&
                       lineas[i].includes('|') &&
                       lineas[i].trim() !== '') {

                    const fila = cuerpo.insertRow();

                    obtenerCeldas(lineas[i]).forEach(function (celda) {

                        const td = fila.insertCell();

                        agregarTextoFormateado(td, celda);

                    });

                    i++;

                }

                contenedor.appendChild(tabla);

                elemento.appendChild(contenedor);

                i--;

                continue;

            }

            // DETECTAR TITULOS

            if (/^#{1,6}\s/.test(linea)) {

                const titulo = document.createElement('strong');

                agregarTextoFormateado(
                    titulo,
                    linea.replace(/^#{1,6}\s+/, '')
                );

                elemento.appendChild(titulo);

            } else {

                const textoLimpio = linea.replace(
                    /^\s*[-*]\s+/,
                    '• '
                );

                agregarTextoFormateado(elemento, textoLimpio);

            }

            if (i < lineas.length - 1) {

                elemento.appendChild(
                    document.createTextNode('\n')
                );

            }

        }

    }

    // AGREGAR MENSAJES

    function agregarMensaje(texto, clase) {

        const div = document.createElement('div');

        div.className = clase;

        div.textContent = texto;

        mensajes.appendChild(div);

        mensajes.scrollTop = mensajes.scrollHeight;

        return div;

    }

    // ANIMACION DE ESCRITURA

    function mostrarEscribiendo() {

        const div = document.createElement('div');

        div.className = 'chatbot-bot chatbot-escribiendo';

        div.setAttribute(
            'aria-label',
            'El asistente está escribiendo'
        );

        for (let i = 0; i < 3; i++) {

            div.appendChild(document.createElement('span'));

        }

        mensajes.appendChild(div);

        mensajes.scrollTop = mensajes.scrollHeight;

        return div;

    }

    // ENVIAR MENSAJE AL BACKEND

    async function enviarMensaje(texto) {

        texto = texto.trim();

        if (!texto || procesando || texto.length > 1000) return;

        procesando = true;

        agregarMensaje(texto, 'chatbot-usuario');

        entrada.value = '';

        entrada.disabled = true;

        botonEnviar.disabled = true;

        sugerencias.forEach(boton => boton.disabled = true);

        const esperando = mostrarEscribiendo();

        try {

            const respuesta = await fetch(
                "{{ route('chatbot.mensaje') }}",
                {
                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': "{{ csrf_token() }}"
                    },

                    body: JSON.stringify({
                        mensaje: texto,
                        historial: historial
                    })
                }
            );

            const datos = await respuesta.json();

            if (!respuesta.ok || datos.ok === false) {

                throw new Error(
                    datos.error || 'No se pudo obtener respuesta.'
                );

            }

            esperando.className = 'chatbot-bot';

            esperando.removeAttribute('aria-label');

            const textoRespuesta =
                datos.respuesta || 'No recibí una respuesta.';

            formatearRespuesta(
                esperando,
                textoRespuesta
            );

            // GUARDAR HISTORIAL DE CONVERSACION

            if (typeof datos.respuesta === 'string' &&
                datos.respuesta.trim()) {

                historial.push(
                    {
                        role: 'user',
                        text: texto
                    },
                    {
                        role: 'model',
                        text: datos.respuesta
                    }
                );

                // CONSERVAR LOS ULTIMOS 10 MENSAJES

                historial = historial.slice(-10);

            }

        } catch (error) {

            esperando.className = 'chatbot-bot';

            esperando.removeAttribute('aria-label');

            esperando.textContent =
                'No pude responder en este momento. Intenta nuevamente.';

            console.error('Error del chatbot:', error);

        } finally {

            procesando = false;

            entrada.disabled = false;

            botonEnviar.disabled = false;

            sugerencias.forEach(boton => boton.disabled = false);

            mensajes.scrollTop = mensajes.scrollHeight;

            if (ventana.style.display === 'flex') {

                entrada.focus();

            }

        }

    }

    // ENVIAR DESDE FORMULARIO

    formulario.addEventListener('submit', function (e) {

        e.preventDefault();

        enviarMensaje(entrada.value);

    });

    // ENVIAR PREGUNTAS RAPIDAS

    sugerencias.forEach(function (boton) {

        boton.addEventListener('click', function () {

            enviarMensaje(boton.dataset.pregunta);

        });

    });

}

if (document.readyState === 'loading') {

    document.addEventListener(
        'DOMContentLoaded',
        iniciarChatbotArtcraft
    );

} else {

    iniciarChatbotArtcraft();

}

document.addEventListener('turbo:load', iniciarChatbotArtcraft);

</script>
