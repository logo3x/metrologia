/**
 * Modo campo sin conexión (RF-15).
 *
 * - «Descargar trabajo» guarda en IndexedDB las calibraciones del metrólogo,
 *   los instrumentos por calibrar y los patrones.
 * - Cada captura se guarda en el dispositivo con un UUID y la versión de la
 *   calibración que se descargó. «Sincronizar» la envía cuando hay señal; el
 *   servidor recalcula la hoja y aplica las mismas reglas del panel.
 * - Solo se sincronizan las capturas de quien tiene la sesión abierta.
 */

const raiz = document.getElementById('campo')
const url = {
    datos: raiz.dataset.datos,
    sincronizar: raiz.dataset.sincronizar,
    login: raiz.dataset.login,
    sw: raiz.dataset.sw,
    alcance: raiz.dataset.alcance,
}
const usuarioDeLaSesion = Number(raiz.dataset.usuario)
const MAXIMO_LECTURAS = 5

const estado = { usuario: null, items: [], patrones: [], capturas: [], generadoAt: null, token: null, vista: 'lista', itemId: null }

// ---------------------------------------------------------------- IndexedDB

function abrirBase() {
    return new Promise((resolver, fallar) => {
        const peticion = indexedDB.open('lims-campo', 1)
        peticion.onupgradeneeded = () => {
            const base = peticion.result
            base.createObjectStore('meta')
            base.createObjectStore('items', { keyPath: 'id' })
            base.createObjectStore('capturas', { keyPath: 'uuid' })
        }
        peticion.onsuccess = () => resolver(peticion.result)
        peticion.onerror = () => fallar(peticion.error)
    })
}

const base = await abrirBase()

function transaccion(almacen, modo, operacion) {
    return new Promise((resolver, fallar) => {
        const tx = base.transaction(almacen, modo)
        const resultado = operacion(tx.objectStore(almacen))
        tx.oncomplete = () => resolver(resultado?.result)
        tx.onerror = () => fallar(tx.error)
    })
}

const db = {
    todos: (almacen) => transaccion(almacen, 'readonly', (s) => s.getAll()),
    leer: (almacen, clave) => transaccion(almacen, 'readonly', (s) => s.get(clave)),
    guardar: (almacen, valor, clave) => transaccion(almacen, 'readwrite', (s) => (clave === undefined ? s.put(valor) : s.put(valor, clave))),
    borrar: (almacen, clave) => transaccion(almacen, 'readwrite', (s) => s.delete(clave)),
    reemplazar: (almacen, valores) => transaccion(almacen, 'readwrite', (s) => {
        s.clear()
        valores.forEach((v) => s.put(v))
    }),
}

// ---------------------------------------------------------------- Utilidades

const esc = (texto) => String(texto ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

const numero = (valor) => {
    if (valor === null || valor === undefined || String(valor).trim() === '') return null
    const n = Number(String(valor).replace(',', '.'))
    return Number.isFinite(n) ? n : null
}

const formato = (n, decimales = 4) => (n === null ? '—' : Number(n.toFixed(decimales)).toLocaleString('es-CO', { maximumFractionDigits: decimales }))

// crypto.randomUUID solo existe con HTTPS o en localhost.
const nuevoUuid = () => crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
    (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16))

const hoy = () => new Date().toLocaleDateString('en-CA')

function avisar(mensaje, tipo = 'info') {
    const caja = document.getElementById('aviso')
    const colores = { info: 'bg-sky-50 text-sky-800 ring-sky-200', ok: 'bg-green-50 text-green-800 ring-green-200', error: 'bg-red-50 text-red-800 ring-red-200' }
    caja.innerHTML = mensaje ? `<div class="rounded-lg px-3 py-2 text-sm ring-1 ${colores[tipo]}">${mensaje}</div>` : ''
    caja.classList.toggle('hidden', !mensaje)
}

function pedirLogin() {
    avisar(`Su sesión venció. Lo capturado sigue guardado en este dispositivo. <a class="font-semibold underline" href="${esc(url.login)}">Inicie sesión</a> y vuelva a sincronizar.`, 'error')
}

// ---------------------------------------------------------------- Datos

async function cargarLocal() {
    estado.usuario = (await db.leer('meta', 'usuario')) ?? null
    estado.patrones = (await db.leer('meta', 'patrones')) ?? []
    estado.generadoAt = (await db.leer('meta', 'generado_at')) ?? null
    estado.token = (await db.leer('meta', 'token')) ?? document.querySelector('meta[name=csrf-token]').content
    estado.items = await db.todos('items')
    estado.capturas = await db.todos('capturas')
}

async function descargar({ silencioso = false } = {}) {
    if (!navigator.onLine) {
        if (!silencioso) avisar('Sin conexión: se muestra el último trabajo descargado.')
        return false
    }

    const respuesta = await fetch(url.datos, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => null)

    if (respuesta?.status === 401) {
        pedirLogin()
        return false
    }

    if (!respuesta?.ok) {
        if (!silencioso) avisar('No se pudo descargar el trabajo. Intente de nuevo.', 'error')
        return false
    }

    const datos = await respuesta.json()

    // Otra persona usó este dispositivo: su trabajo no se mezcla.
    if (estado.usuario && estado.usuario.id !== datos.usuario.id) {
        await db.reemplazar('items', [])
    }

    await db.guardar('meta', datos.usuario, 'usuario')
    await db.guardar('meta', datos.patrones, 'patrones')
    await db.guardar('meta', datos.generado_at, 'generado_at')
    await db.guardar('meta', datos.token, 'token')
    await db.reemplazar('items', datos.items)
    await cargarLocal()

    if (!silencioso) avisar(`Trabajo descargado: ${datos.items.length} instrumento(s). Ya puede trabajar sin conexión.`, 'ok')

    return true
}

function capturasPendientes() {
    return estado.capturas.filter((c) => c.usuario_id === usuarioDeLaSesion && ['pendiente', 'conflicto', 'rechazada'].includes(c.estado))
}

// Una sola sincronización a la vez: al volver la señal, el aviso «en línea»
// y el botón pueden coincidir y enviarían la misma captura dos veces.
let sincronizacionEnCurso = null

function sincronizar(opciones = {}) {
    sincronizacionEnCurso ??= enviarCapturas(opciones).finally(() => {
        sincronizacionEnCurso = null
    })

    return sincronizacionEnCurso
}

async function enviarCapturas({ sobrescribir = null, reintento = false } = {}) {
    const envio = capturasPendientes().filter((c) => c.estado === 'pendiente' || c.uuid === sobrescribir)

    if (envio.length === 0) {
        avisar(capturasPendientes().length
            ? 'Las capturas que quedan tienen observaciones: ábralas en la lista para corregirlas o decidir.'
            : 'No hay capturas pendientes por enviar.')
        return
    }

    if (!navigator.onLine) {
        avisar('Sin conexión. Las capturas quedan guardadas; se enviarán cuando vuelva la señal.')
        return
    }

    const respuesta = await fetch(url.sincronizar, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': estado.token },
        body: JSON.stringify({ capturas: envio.map((c) => ({ ...c, sobrescribir: c.uuid === sobrescribir })) }),
    }).catch(() => null)

    if (respuesta?.status === 401) return pedirLogin()

    // Token vencido: se pide uno nuevo y se reintenta una vez.
    if (respuesta?.status === 419 && !reintento) {
        if (await descargar({ silencioso: true })) return enviarCapturas({ sobrescribir, reintento: true })
        return pedirLogin()
    }

    if (!respuesta?.ok) return avisar('No se pudo sincronizar. Las capturas siguen guardadas; intente de nuevo.', 'error')

    const { resultados } = await respuesta.json()
    let enviadas = 0

    for (const resultado of resultados) {
        const captura = estado.capturas.find((c) => c.uuid === resultado.uuid)
        if (!captura) continue

        if (['aplicada', 'ya_aplicada'].includes(resultado.estado)) {
            enviadas++
            await db.borrar('capturas', captura.uuid)
        } else {
            await db.guardar('capturas', { ...captura, estado: resultado.estado, mensaje: resultado.mensaje })
        }
    }

    await descargar({ silencioso: true })
    await cargarLocal()

    const problemas = capturasPendientes().filter((c) => c.estado !== 'pendiente').length
    avisar(
        `${enviadas} captura(s) sincronizada(s).${problemas ? ` ${problemas} con observaciones: revíselas en la lista.` : ' Envíelas a revisión desde el panel.'}`,
        problemas ? 'error' : 'ok',
    )
    pintar()
}

async function guardarCaptura(item, datos) {
    const existente = estado.capturas.find((c) => c.item_id === item.id && c.usuario_id === usuarioDeLaSesion)
    // Cada versión guardada lleva su propio UUID: si la anterior ya llegó al
    // servidor, reusar el suyo haría que esta edición se tomara por repetida.
    const captura = {
        uuid: nuevoUuid(),
        item_id: item.id,
        usuario_id: usuarioDeLaSesion,
        version: item.calibracion?.version ?? null,
        capturado_at: new Date().toISOString(),
        datos,
        estado: 'pendiente',
        mensaje: null,
    }

    if (existente) await db.borrar('capturas', existente.uuid)
    await db.guardar('capturas', captura)
    await cargarLocal()
}

// ---------------------------------------------------------------- Vistas

function etiquetaEstado(item) {
    const captura = estado.capturas.find((c) => c.item_id === item.id && c.usuario_id === usuarioDeLaSesion)
    const etiquetas = {
        pendiente: ['Capturada, sin enviar', 'bg-amber-100 text-amber-800'],
        conflicto: ['Conflicto', 'bg-red-100 text-red-800'],
        rechazada: ['Rechazada', 'bg-red-100 text-red-800'],
    }

    if (captura) return [...etiquetas[captura.estado], captura]
    if (item.calibracion) return [item.calibracion.estado, 'bg-sky-100 text-sky-800', null]

    return ['Por calibrar', 'bg-slate-200 text-slate-700', null]
}

function pintarLista() {
    const vista = document.getElementById('vista')

    if (!estado.usuario) {
        vista.innerHTML = '<div class="rounded-xl bg-white p-5 text-center shadow-sm"><p class="font-semibold">Aún no hay trabajo en este dispositivo.</p><p class="mt-1 text-sm text-slate-500">Con conexión, toque «Descargar trabajo» antes de ir a planta.</p></div>'
        return
    }

    const huerfanas = capturasPendientes().filter((c) => !estado.items.some((i) => i.id === c.item_id))

    vista.innerHTML = `
        <p class="mb-3 text-sm text-slate-500">${esc(estado.usuario.nombre)} · ${estado.items.length} instrumento(s)</p>
        <ul class="space-y-3">
            ${estado.items.map((item) => {
                const [texto, clases, captura] = etiquetaEstado(item)
                return `<li>
                    <button type="button" data-item="${item.id}" class="w-full rounded-xl bg-white p-4 text-left shadow-sm ring-1 ring-slate-200 active:bg-slate-50">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold">${esc(item.instrumento.descripcion)}</p>
                                <p class="text-sm text-slate-500">${esc(item.instrumento.detalle)}</p>
                                <p class="mt-1 text-xs text-slate-500">${esc(item.orden)} · ${esc(item.cliente)}${item.en_sitio ? ' · En sitio' : ''}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${clases}">${esc(texto)}</span>
                        </div>
                        ${captura?.mensaje ? `<p class="mt-2 text-sm text-red-700">${esc(captura.mensaje)}</p>` : ''}
                        ${item.calibracion?.motivo_devolucion ? `<p class="mt-2 text-sm text-red-700">Devuelta: ${esc(item.calibracion.motivo_devolucion)}</p>` : ''}
                    </button>
                    ${captura?.estado === 'conflicto' ? `<button type="button" data-sobrescribir="${captura.uuid}" class="mt-1 w-full rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white">Sobrescribir con lo capturado</button>` : ''}
                </li>`
            }).join('')}
        </ul>
        ${huerfanas.length ? `<p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">${huerfanas.length} captura(s) de instrumentos que ya no están en su trabajo: se enviarán al sincronizar.</p>` : ''}`

    vista.querySelectorAll('[data-item]').forEach((b) => b.addEventListener('click', () => abrir(Number(b.dataset.item))))
    vista.querySelectorAll('[data-sobrescribir]').forEach((b) => b.addEventListener('click', () => {
        if (confirm('Se reemplazará lo que hay en el servidor por lo capturado en este dispositivo. ¿Continuar?')) sincronizar({ sobrescribir: b.dataset.sobrescribir })
    }))
}

function datosIniciales(item) {
    const captura = estado.capturas.find((c) => c.item_id === item.id && c.usuario_id === usuarioDeLaSesion)
    const descargados = item.calibracion?.datos ?? {}

    return captura?.datos ?? {
        ...descargados,
        fecha_calibracion: descargados.fecha_calibracion ?? hoy(),
        unidad: descargados.unidad ?? item.magnitud.unidad,
        resolucion: descargados.resolucion ?? primerNumero(item.instrumento.resolucion),
        k_patron: descargados.k_patron ?? 2,
        factor_cobertura: descargados.factor_cobertura ?? 2,
        patrones: descargados.patrones ?? [],
        puntos: descargados.puntos?.length ? descargados.puntos : [],
    }
}

/** «0,1 psi» → «0,1»: la resolución del instrumento como valor inicial. */
function primerNumero(texto) {
    return String(texto ?? '').match(/-?\d+(?:[.,]\d+)?/)?.[0] ?? null
}

function campo(nombre, etiqueta, valor, extra = '') {
    return `<label class="block text-sm"><span class="font-medium">${etiqueta}</span>
        <input name="${nombre}" value="${esc(valor ?? '')}" ${extra} class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base focus:border-marca focus:outline-none"></label>`
}

function filaDeLecturas(clase, valores, cantidad) {
    const lista = valores.length ? valores : Array(cantidad).fill('')
    return lista.map((v) => `<input inputmode="decimal" class="${clase} w-20 rounded-md border border-slate-300 px-2 py-2 text-center" value="${esc(v ?? '')}">`).join('')
}

function htmlPunto(item, punto = {}) {
    const lecturas = item.magnitud.lecturas
    return `<div class="punto rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200">
        <div class="flex items-center gap-2">
            <label class="text-sm font-medium">Referencia</label>
            <input inputmode="decimal" class="referencia w-28 rounded-md border border-slate-300 px-2 py-2" value="${esc(punto.referencia ?? '')}">
            <button type="button" class="quitar-punto ml-auto text-sm text-red-700">Quitar</button>
        </div>
        <p class="mt-2 text-xs font-medium text-slate-600">${item.magnitud.con_descenso ? 'Subiendo' : 'Lecturas'}</p>
        <div class="subiendo mt-1 flex flex-wrap gap-2">${filaDeLecturas('lectura', punto.lecturas ?? [], lecturas)}</div>
        ${item.magnitud.con_descenso ? `<p class="mt-2 text-xs font-medium text-slate-600">Bajando</p>
            <div class="bajando mt-1 flex flex-wrap gap-2">${filaDeLecturas('lectura-descenso', punto.lecturas_descenso ?? [], lecturas)}</div>` : ''}
        <div class="mt-2 flex gap-3 text-sm">
            <button type="button" class="mas-lectura text-marca">+ lectura</button>
            <button type="button" class="menos-lectura text-slate-500">− lectura</button>
        </div>
        <p class="calculo mt-2 text-xs text-slate-600"></p>
    </div>`
}

function calcularPunto(div) {
    const ref = numero(div.querySelector('.referencia').value)
    const valores = (selector) => [...div.querySelectorAll(selector)].map((i) => numero(i.value)).filter((n) => n !== null)
    const subiendo = valores('.lectura')
    const bajando = valores('.lectura-descenso')
    const todas = [...subiendo, ...bajando]
    const salida = div.querySelector('.calculo')

    if (ref === null || subiendo.length === 0) {
        salida.textContent = 'Falta la referencia o una lectura.'
        return
    }

    const promedio = (lista) => lista.reduce((a, b) => a + b, 0) / lista.length
    const prom = promedio(todas)
    const partes = [`Promedio ${formato(prom)}`, `error ${prom - ref > 0 ? '+' : ''}${formato(prom - ref)}`]
    if (bajando.length) partes.push(`histéresis ${formato(Math.abs(promedio(bajando) - promedio(subiendo)))}`)
    salida.textContent = partes.join(' · ') + ' · U se calcula al sincronizar.'
}

function pintarItem(item) {
    const datos = datosIniciales(item)
    // Solo los patrones de la magnitud del instrumento (todos, si no hay ninguno de ella).
    const deLaMagnitud = estado.patrones.filter((p) => p.magnitud_id === item.magnitud.id)
    const patrones = deLaMagnitud.length ? deLaMagnitud : estado.patrones
    const vista = document.getElementById('vista')

    vista.innerHTML = `
        <button type="button" id="volver" class="mb-3 text-sm font-medium text-marca">← Volver a la lista</button>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-bold">${esc(item.instrumento.descripcion)}</h2>
            <p class="text-sm text-slate-500">${esc(item.instrumento.detalle)}</p>
            <p class="mt-1 text-xs text-slate-500">${esc(item.orden)} · ${esc(item.cliente)} · ${esc(item.magnitud.nombre)} (${esc(item.magnitud.hoja)})</p>
        </div>
        <form id="formulario" class="mt-4 space-y-4">
            <section class="grid grid-cols-2 gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <h3 class="col-span-2 font-semibold">Condiciones</h3>
                <div class="col-span-2">${campo('fecha_calibracion', 'Fecha', datos.fecha_calibracion, `type="date" max="${hoy()}" required`)}</div>
                ${campo('temperatura_ambiente', 'Temperatura (°C)', datos.temperatura_ambiente, 'inputmode="decimal" required')}
                ${campo('humedad_relativa', 'Humedad (%)', datos.humedad_relativa, 'inputmode="decimal" required')}
                ${campo('unidad', 'Unidad', datos.unidad)}
                ${campo('resolucion', 'Resolución', datos.resolucion, 'inputmode="decimal"')}
                ${campo('incertidumbre_patron', 'U del patrón', datos.incertidumbre_patron, 'inputmode="decimal"')}
                ${campo('k_patron', 'k del patrón', datos.k_patron, 'inputmode="decimal"')}
                ${campo('factor_cobertura', 'k del certificado', datos.factor_cobertura, 'inputmode="decimal"')}
                ${campo('emp', 'EMP (opcional)', datos.emp, 'inputmode="decimal"')}
            </section>
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <h3 class="font-semibold">Patrones usados</h3>
                <div class="mt-2 space-y-2">
                    ${patrones.map((p) => `<label class="flex items-start gap-2 text-sm ${p.usable ? '' : 'opacity-50'}">
                        <input type="checkbox" name="patrones" value="${p.id}" ${datos.patrones?.includes(p.id) ? 'checked' : ''} ${p.usable ? '' : 'disabled'} class="mt-1 size-5">
                        <span><strong>${esc(p.codigo)}</strong> ${esc(p.nombre)}<br><span class="text-xs text-slate-500">${esc(p.estado)} · vence ${esc(p.vence)}${p.incertidumbre ? ` · U ${esc(p.incertidumbre)}` : ''}</span></span>
                    </label>`).join('')}
                </div>
            </section>
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <h3 class="font-semibold">Puntos de medición</h3>
                <div id="puntos" class="mt-2 space-y-3">${(datos.puntos ?? []).map((p) => htmlPunto(item, p)).join('')}</div>
                <button type="button" id="agregar-punto" class="mt-3 w-full rounded-lg px-3 py-2.5 text-sm font-semibold text-marca ring-1 ring-marca/40">Agregar punto</button>
            </section>
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <label class="block text-sm"><span class="font-medium">Observaciones</span>
                    <textarea name="observaciones" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">${esc(datos.observaciones ?? '')}</textarea></label>
            </section>
            <button type="submit" class="w-full rounded-lg bg-marca px-4 py-3 font-semibold text-white">Guardar en el dispositivo</button>
            <p class="text-center text-xs text-slate-500">Se guarda aquí aunque no haya señal. Luego toque «Sincronizar».</p>
        </form>`

    const contenedor = vista.querySelector('#puntos')
    const enlazarPunto = (div) => {
        div.addEventListener('input', () => calcularPunto(div))
        div.querySelector('.quitar-punto').addEventListener('click', () => div.remove())
        div.querySelector('.mas-lectura').addEventListener('click', () => {
            div.querySelectorAll('.subiendo, .bajando').forEach((fila) => {
                if (fila.children.length < MAXIMO_LECTURAS) fila.insertAdjacentHTML('beforeend', filaDeLecturas(fila.classList.contains('bajando') ? 'lectura-descenso' : 'lectura', [''], 1))
            })
        })
        div.querySelector('.menos-lectura').addEventListener('click', () => {
            div.querySelectorAll('.subiendo, .bajando').forEach((fila) => fila.children.length > 1 && fila.lastElementChild.remove())
            calcularPunto(div)
        })
        calcularPunto(div)
    }

    contenedor.querySelectorAll('.punto').forEach(enlazarPunto)
    vista.querySelector('#agregar-punto').addEventListener('click', () => {
        contenedor.insertAdjacentHTML('beforeend', htmlPunto(item))
        enlazarPunto(contenedor.lastElementChild)
    })
    vista.querySelector('#volver').addEventListener('click', () => abrir(null))
    vista.querySelector('#formulario').addEventListener('submit', async (evento) => {
        evento.preventDefault()
        const form = new FormData(evento.target)
        const valores = (div, selector) => [...div.querySelectorAll(selector)].map((i) => i.value.trim()).filter((v) => v !== '')

        await guardarCaptura(item, {
            ...item.calibracion?.datos,
            ...Object.fromEntries(['fecha_calibracion', 'temperatura_ambiente', 'humedad_relativa', 'unidad', 'resolucion', 'incertidumbre_patron', 'k_patron', 'factor_cobertura', 'emp', 'observaciones']
                .map((nombre) => [nombre, form.get(nombre)?.toString().trim() || null])),
            // Con EMP la conformidad la decide la regla de decisión en el servidor.
            resultado: form.get('emp') ? null : 'no_aplica',
            patrones: form.getAll('patrones').map(Number),
            puntos: [...contenedor.querySelectorAll('.punto')].map((div) => ({
                referencia: div.querySelector('.referencia').value.trim(),
                lecturas: valores(div, '.lectura'),
                lecturas_descenso: valores(div, '.lectura-descenso'),
            })).filter((p) => p.referencia !== '' || p.lecturas.length),
        })

        avisar('Captura guardada en el dispositivo.', 'ok')
        abrir(null)
    })
}

function abrir(itemId) {
    estado.itemId = itemId
    pintar()
    window.scrollTo({ top: 0 })
}

function pintar() {
    const item = estado.items.find((i) => i.id === estado.itemId)
    item ? pintarItem(item) : pintarLista()

    const pendientes = capturasPendientes().length
    document.getElementById('btn-sincronizar').textContent = pendientes ? `Sincronizar (${pendientes})` : 'Sincronizar'
    document.getElementById('resumen-descarga').textContent = estado.generadoAt
        ? `Trabajo descargado el ${new Date(estado.generadoAt).toLocaleString('es-CO')}`
        : ''
}

function pintarConexion() {
    const etiqueta = document.getElementById('conexion')
    etiqueta.textContent = navigator.onLine ? 'En línea' : 'Sin conexión'
    etiqueta.className = `rounded-full px-3 py-1 text-xs font-semibold ${navigator.onLine ? 'bg-green-500/90' : 'bg-red-500/90'}`
    document.getElementById('btn-descargar').disabled = !navigator.onLine
}

// ---------------------------------------------------------------- Arranque

document.getElementById('btn-descargar').addEventListener('click', async () => {
    if (capturasPendientes().length && !confirm('Tiene capturas sin enviar. Se conservan, pero conviene sincronizar primero. ¿Descargar de todos modos?')) return
    await descargar()
    pintar()
})
document.getElementById('btn-sincronizar').addEventListener('click', () => sincronizar())
window.addEventListener('online', async () => {
    pintarConexion()
    if (capturasPendientes().some((c) => c.estado === 'pendiente')) await sincronizar()
})
window.addEventListener('offline', pintarConexion)

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(url.sw, { scope: url.alcance }).then(async (registro) => {
        await navigator.serviceWorker.ready
        // Guarda la pantalla y sus archivos para abrirla sin conexión.
        const recursos = [url.alcance, ...[...document.querySelectorAll('link[rel=stylesheet], script[src], link[rel=modulepreload], link[rel=icon]')].map((e) => e.href || e.src)]
        ;(registro.active ?? navigator.serviceWorker.controller)?.postMessage({ tipo: 'guardar', recursos })
    }).catch(() => avisar('Este navegador no permite el modo sin conexión aquí (requiere HTTPS).', 'error'))
}

pintarConexion()
await cargarLocal()

if (!estado.usuario || estado.usuario.id !== usuarioDeLaSesion) {
    await descargar({ silencioso: estado.usuario !== null })
}

pintar()
