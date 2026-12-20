<?php

use App\Http\Controllers\AccommodationController;
use App\Http\Controllers\AccommodationEnquiryController;
use Illuminate\Support\Facades\Route;

Route::prefix('accommodation')->name('accommodation.')->controller(AccommodationController::class)->group(function (): void {
    Route::get('/', 'home')->name('home');
    Route::get('rooms', 'rooms')->name('rooms');
    Route::post('rooms', 'filterRooms')->name('rooms.filter');
    Route::post('rooms/reset', 'resetRoomSearch')->name('rooms.reset');
    Route::get('rooms/{slug}', 'room')->name('room');
    Route::get('packages/{slug}', 'package')->name('package');
    Route::get('journeys/{slug}', 'journey')->name('journey');
    Route::get('contact', [AccommodationEnquiryController::class, 'contact'])->name('contact');
    Route::get('enquiry/{kind}/{selection}', [AccommodationEnquiryController::class, 'show'])->name('enquiry.show');
    Route::post('enquiry/{kind}/{selection}', [AccommodationEnquiryController::class, 'store'])->middleware('throttle:6,1,accommodation-enquiry')->name('enquiry.store');
    Route::get('policies/download', 'policyDocument')->name('policy.download');
    Route::get('privacy', 'privacy')->name('privacy');
    Route::get('{page}', 'page')->whereIn('page', ['airport-transfers', 'kosher-meals', 'packages', 'gallery', 'policies', 'faqs'])->name('page');
    Route::get('booking', 'booking')->name('booking');
    Route::post('booking', 'advance')->middleware('throttle:20,1,accommodation-checkout')->name('advance');
    Route::get('booking/payment', 'review')->name('review');
    Route::post('booking/payment', 'reserve')->middleware('throttle:8,1,accommodation-reserve')->name('reserve');
    Route::get('booking/confirmation', 'confirmation')->middleware('signed:relative')->name('confirmation');
    Route::post('booking/pay', 'pay')->middleware(['signed:relative', 'throttle:8,1,accommodation-pay'])->name('pay');
    Route::get('booking/document/{document}', 'document')->whereIn('document', ['invoice', 'receipt', 'calendar', 'terms'])->middleware('signed:relative')->name('document');
    Route::get('booking/ticket/{ticket}', 'ticket')->where('ticket', 'stay|[0-9]{1,18}')->middleware('signed:relative')->name('ticket');
    Route::get('booking/callback', 'callback')->middleware('throttle:120,1,accommodation-callback')->name('callback');
    Route::get('booking/ipn', 'ipn')->middleware('throttle:120,1,accommodation-ipn')->name('ipn');
    Route::get('manage-booking', 'manage')->name('manage');
    Route::get('manage-booking/enquiry', [AccommodationEnquiryController::class, 'track'])->name('enquiry.track');
    Route::post('manage-booking/enquiry', [AccommodationEnquiryController::class, 'openTracking'])->middleware('throttle:8,1,accommodation-enquiry-access')->name('enquiry.access');
    Route::post('manage-booking/enquiry/close', [AccommodationEnquiryController::class, 'closeTracking'])->name('enquiry.close');
    Route::post('manage-booking', 'lookup')->middleware('throttle:5,1,accommodation-lookup')->name('lookup');
    Route::post('manage-booking/request', 'requestChange')->middleware(['signed:relative', 'throttle:6,1,accommodation-change'])->name('request');
    Route::post('manage-booking/add-on/quote', 'previewAddOn')->middleware(['signed:relative', 'throttle:12,1,accommodation-addon-quote'])->name('addon.quote');
    Route::post('manage-booking/add-on', 'addOn')->middleware(['signed:relative', 'throttle:6,1,accommodation-addon'])->name('addon');
});
