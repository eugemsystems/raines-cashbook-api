<?php

test('the home page sends visitors to the sign-in page', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});
