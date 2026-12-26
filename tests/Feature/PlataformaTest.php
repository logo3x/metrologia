<?php

it('responde en la página de inicio', function () {
    $this->get('/')->assertOk();
});

it('lleva al login cuando se entra al panel sin sesión', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});
