<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::benchmarks')->name('home');
Route::livewire('/dashboard', 'pages::benchmarks')->middleware(['auth', 'verified'])->name('dashboard');

require __DIR__.'/settings.php';
