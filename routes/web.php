<?php

use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\DiscordAuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\FieldsOfSorrowController;
use App\Http\Controllers\FileRequestController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PayPalIpnController;
use App\Http\Controllers\PlaytestSignupController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\TestimonialSubmissionController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{project:slug}', [ProjectController::class, 'show'])->name('projects.show');

Route::get('/services', ServiceController::class)->name('services');

Route::get('/store', StoreController::class)->name('store');
Route::get('/status', StatusController::class)->name('status');

Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/cookies', [LegalController::class, 'cookies'])->name('legal.cookies');
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');

Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// Invoices & PayPal
Route::get('/pay', [PaymentController::class, 'lookup'])->name('pay.lookup');
Route::post('/pay', [PaymentController::class, 'find'])->middleware('throttle:public-forms')->name('pay.find');
Route::get('/pay/{invoice:reference}', [PaymentController::class, 'show'])->middleware('throttle:invoices')->name('pay.show');
Route::post('/paypal/ipn', PayPalIpnController::class)->middleware('throttle:ipn')->name('paypal.ipn');

// Fields of Sorrow: the game page, its production fund (paid through the same PayPal IPN endpoint) and playtest sign-ups
Route::get('/fields-of-sorrow', FieldsOfSorrowController::class)->name('fields-of-sorrow');
Route::post('/fields-of-sorrow/donate', [DonationController::class, 'store'])->middleware('throttle:public-forms')->name('fields-of-sorrow.donate');
Route::get('/fields-of-sorrow/donate/{donation}', [DonationController::class, 'checkout'])->name('fields-of-sorrow.checkout');
Route::get('/fields-of-sorrow/thanks/{donation}', [DonationController::class, 'thanks'])->name('fields-of-sorrow.thanks');
Route::post('/fields-of-sorrow/playtest', [PlaytestSignupController::class, 'store'])->middleware('throttle:public-forms')->name('fields-of-sorrow.playtest');
Route::get('/fields-of-sorrow/playtest-terms', [PlaytestSignupController::class, 'terms'])->name('fields-of-sorrow.playtest-terms');

// Testimonial invites
Route::get('/testimonial/{token}', [TestimonialSubmissionController::class, 'show'])->name('testimonial.show');
Route::post('/testimonial/{token}', [TestimonialSubmissionController::class, 'store'])->middleware('throttle:public-forms')->name('testimonial.store');

// Private shares: text snippets, files and photos
Route::middleware('throttle:shares')->group(function () {
    Route::get('/s/{share:slug}', [ShareController::class, 'show'])->name('share.show');
    Route::get('/s/{share:slug}/raw', [ShareController::class, 'raw'])->name('share.raw');
    Route::get('/s/{share:slug}/file', [ShareController::class, 'file'])->name('share.file');
});
Route::post('/s/{share:slug}/unlock', [ShareController::class, 'unlock'])->middleware('throttle:public-forms')->name('share.unlock');

// File requests: a private link for sending files to the studio
Route::prefix('/r/{fileRequest:slug}')->name('file-request.')->group(function () {
    Route::get('/', [FileRequestController::class, 'show'])->middleware('throttle:shares')->name('show');
    Route::post('/unlock', [FileRequestController::class, 'unlock'])->middleware('throttle:public-forms')->name('unlock');
    Route::post('/chunks', [FileRequestController::class, 'chunk'])->middleware('throttle:upload-chunks')->name('chunks');
    Route::post('/files', [FileRequestController::class, 'store'])->middleware('throttle:upload-files')->name('store');
});

// Discord-only authentication
Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [DiscordAuthController::class, 'login'])->name('login');
    Route::get('/auth/discord', [DiscordAuthController::class, 'redirect'])->middleware('throttle:public-forms')->name('auth.discord');
    Route::get('/auth/discord/callback', [DiscordAuthController::class, 'callback'])->name('auth.discord.callback');
});

// Demo admin sign-in — only exists in local/Codespaces environments with DEV_LOGIN=true.
if (app()->environment('local') && config('app.dev_login')) {
    Route::get('/dev/login', DevLoginController::class)->middleware('guest')->name('dev.login');
}

Route::post('/logout', [DiscordAuthController::class, 'logout'])->middleware('auth')->name('logout');
