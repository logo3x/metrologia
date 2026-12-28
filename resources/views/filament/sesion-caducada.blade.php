{{--
    Si una petición de Livewire vuelve con 401 (sesión vencida) o 419 (token
    CSRF vencido, que es lo que pasa cuando la sesión murió), se va al login
    con el aviso en vez de mostrar el diálogo en inglés de Livewire.
--}}
<script>
    document.addEventListener('livewire:init', () => {
        let redirigiendo = false

        Livewire.interceptRequest(({ onError }) => {
            onError(({ response, preventDefault }) => {
                // Contraseña temporal: el servidor indica a dónde ir.
                let destino = response.headers?.get('X-Redirigir')

                if (destino) {
                    preventDefault()
                    window.location.href = destino

                    return
                }

                if (! [401, 419].includes(response.status)) {
                    return
                }

                preventDefault()

                if (redirigiendo) {
                    return
                }

                redirigiendo = true
                window.location.href = @js(filament()->getLoginUrl(['caducada' => 1]))
            })
        })
    })
</script>
