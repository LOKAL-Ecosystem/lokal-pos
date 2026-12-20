<?php

it('sends the API address to the app while developing', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['app.frontend_url' => 'http://localhost:5173']);

    $this->get('/')->assertRedirect('http://localhost:5173');
});

it('shows nothing at the API address anywhere else', function () {
    foreach (['production', 'testing'] as $environment) {
        app()->detectEnvironment(fn (): string => $environment);

        $this->get('/')->assertNotFound();
    }
});
