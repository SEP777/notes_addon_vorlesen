<?php

use Addons\Vorlesen\VoiceController;
use Illuminate\Support\Facades\Route;

// Läuft schon hinter web, auth, verified und addon:vorlesen.
Route::get('vorlesen', [VoiceController::class, 'index'])->name('vorlesen.index');
Route::patch('vorlesen/stimme', [VoiceController::class, 'update'])->middleware('throttle:30,1,vorlesen')->name('vorlesen.voice');
Route::get('vorlesen/probe/{voice}.wav', [VoiceController::class, 'sample'])->middleware('throttle:60,1,vorlesen-probe')->name('vorlesen.sample');
Route::post('vorlesen/probe/{voice}', [VoiceController::class, 'makeSample'])->middleware('throttle:5,1,vorlesen-probe-neu')->name('vorlesen.sample.make');
