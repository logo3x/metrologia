<?php

it('la página de inicio lleva al seguimiento público', function () {
    $this->get('/')->assertRedirect(route('seguimiento'));
});

it('lleva al login cuando se entra al panel sin sesión', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});
