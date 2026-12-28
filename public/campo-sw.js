/*
 * Service worker del modo campo (RF-15). Su alcance es solo /admin/campo:
 * el resto del panel no se guarda ni funciona sin conexión.
 *
 * - La pantalla y el trabajo descargado: primero la red; sin red, la copia.
 * - Los archivos de /build (con huella en el nombre): primero la copia.
 * - Los POST (sincronizar) nunca pasan por la copia.
 */
const CACHE = 'lims-campo-v1'

self.addEventListener('install', () => self.skipWaiting())

self.addEventListener('activate', (evento) => {
    evento.waitUntil((async () => {
        const nombres = await caches.keys()
        await Promise.all(nombres.filter((n) => n.startsWith('lims-campo-') && n !== CACHE).map((n) => caches.delete(n)))
        await self.clients.claim()
    })())
})

// La pantalla avisa qué guardar (ella sabe qué archivos cargó).
self.addEventListener('message', (evento) => {
    if (evento.data?.tipo !== 'guardar') return

    evento.waitUntil((async () => {
        const cache = await caches.open(CACHE)
        await Promise.all((evento.data.recursos ?? []).map(async (recurso) => {
            try {
                const respuesta = await fetch(recurso, { credentials: 'same-origin' })
                if (respuesta.ok && !respuesta.redirected) await cache.put(recurso, respuesta)
            } catch {
                // Sin red en este momento: se guardará la próxima vez.
            }
        }))
    })())
})

self.addEventListener('fetch', (evento) => {
    const peticion = evento.request

    if (peticion.method !== 'GET') return

    const ruta = new URL(peticion.url)

    if (ruta.origin !== self.location.origin) return

    if (ruta.pathname.includes('/build/')) {
        evento.respondWith(primeroLaCopia(peticion))
        return
    }

    if (ruta.href.startsWith(self.registration.scope)) {
        evento.respondWith(primeroLaRed(peticion))
    }
})

async function primeroLaCopia(peticion) {
    const copia = await caches.match(peticion)
    if (copia) return copia

    const respuesta = await fetch(peticion)
    if (respuesta.ok) (await caches.open(CACHE)).put(peticion, respuesta.clone())

    return respuesta
}

async function primeroLaRed(peticion) {
    try {
        const respuesta = await fetch(peticion)

        // Una redirección (sesión vencida → login) no reemplaza la copia buena.
        if (respuesta.ok && !respuesta.redirected) {
            (await caches.open(CACHE)).put(peticion, respuesta.clone())
        }

        return respuesta
    } catch (error) {
        const copia = await caches.match(peticion, { ignoreSearch: true })
        if (copia) return copia

        throw error
    }
}
