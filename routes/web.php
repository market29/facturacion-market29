<?php

use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DianController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ResolutionController;
use App\Http\Controllers\TrmController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('trm', TrmController::class)->name('trm');
    Route::get('reportes', ReporteController::class)->name('reportes');

    Route::resource('documentos', DocumentController::class)->only(['index', 'create', 'store', 'show', 'destroy'])->parameters(['documentos' => 'document']);
    Route::post('documentos/{document}/enviar', [DocumentController::class, 'enviar'])->name('documentos.enviar');
    Route::post('documentos/{document}/actualizar', [DocumentController::class, 'actualizar'])->name('documentos.actualizar');
    Route::post('documentos/{document}/refirmar', [DocumentController::class, 'refirmar'])->name('documentos.refirmar');
    Route::post('documentos/{document}/email', [DocumentController::class, 'email'])->name('documentos.email');
    Route::post('documentos/{document}/pago', [DocumentController::class, 'pago'])->name('documentos.pago');
    Route::get('documentos/{document}/pdf', [DocumentController::class, 'pdf'])->name('documentos.pdf');
    Route::get('documentos/{document}/xml', [DocumentController::class, 'xml'])->name('documentos.xml');

    Route::resource('contactos', ContactController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['contactos' => 'contact']);
    Route::resource('productos', ProductController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['productos' => 'product']);

    Route::get('configuracion/empresa', [CompanyController::class, 'edit'])->name('empresa.edit');
    Route::put('configuracion/empresa', [CompanyController::class, 'update'])->name('empresa.update');
    Route::resource('configuracion/resoluciones', ResolutionController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['resoluciones' => 'resolution'])->names('resoluciones');
    Route::post('configuracion/resoluciones/dian', [ResolutionController::class, 'dian'])->name('resoluciones.dian');
    Route::get('configuracion/dian', [DianController::class, 'index'])->name('dian.index');
    Route::post('configuracion/dian/prueba', [DianController::class, 'prueba'])->name('dian.prueba');
    Route::post('configuracion/dian/estados', [DianController::class, 'estados'])->name('dian.estados');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
