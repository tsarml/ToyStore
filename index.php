<?php

require 'vendor/autoload.php';

Flight::route('/', function() {
    echo 'Bienvenue dans ToyStore !';
});

Flight::start();