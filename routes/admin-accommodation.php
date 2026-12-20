<?php

use App\Http\Controllers\Admin\AccommodationController;
use App\Http\Controllers\Admin\InboxController;
use App\Support\StaffAudit;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/accommodation')->name('admin.accommodation.')->middleware(['auth', 'auth.session', StaffAudit::class])
    ->controller(AccommodationController::class)->group(function (): void {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::post('notifications/read', 'markNotificationsRead')->name('notifications.read');
        Route::post('notifications/{alert}/retry-email', 'retryNotificationEmail')->whereNumber('alert')->middleware('throttle:10,1,accommodation-alert-retry')->name('notifications.retry-email');
        Route::get('enquiries', [InboxController::class, 'index'])->name('enquiries.index');
        Route::post('enquiries/find', [InboxController::class, 'findEnquiry'])->name('enquiries.find');
        Route::get('enquiries/pulse', [InboxController::class, 'pulse'])->middleware('throttle:120,1,accommodation-enquiries-pulse')->name('enquiries.pulse');
        Route::get('enquiries/{message}', [InboxController::class, 'show'])->whereNumber('message')->name('enquiries.show');
        Route::patch('enquiries/{message}', [InboxController::class, 'update'])->whereNumber('message')->name('enquiries.update');
        Route::post('enquiries/{message}/reply', [InboxController::class, 'reply'])->whereNumber('message')->middleware('throttle:12,1,accommodation-inbox-reply')->name('enquiries.reply');
        Route::post('enquiries/{message}/reference', [InboxController::class, 'resendEnquiryReference'])->whereNumber('message')->middleware('throttle:6,1,accommodation-enquiry-reference')->name('enquiries.reference');
        Route::delete('enquiries/{message}', [InboxController::class, 'destroy'])->whereNumber('message')->name('enquiries.destroy');
        Route::get('bookings/new', 'createBooking')->name('booking.create');
        Route::post('bookings', 'storeBooking')->name('booking.store');
        Route::get('bookings/{id}', 'booking')->whereNumber('id')->name('booking');
        Route::get('bookings/{id}/document/{document}', 'document')->whereNumber('id')->whereIn('document', ['invoice', 'receipt'])->name('document');
        Route::patch('bookings/{id}', 'bookingStatus')->whereNumber('id')->name('booking.status');
        Route::post('bookings/{id}/reply', 'replyToBooking')->whereNumber('id')->middleware('throttle:12,1,accommodation-booking-reply')->name('booking.reply');
        Route::patch('bookings/{id}/stay', 'amendStay')->whereNumber('id')->name('booking.amend');
        Route::post('bookings/{id}/payment', 'recordPayment')->whereNumber('id')->name('payment');
        Route::post('bookings/{id}/payment/reconcile', 'reconcilePayment')->whereNumber('id')->name('payment.reconcile');
        Route::patch('requests/{id}', 'resolveRequest')->whereNumber('id')->name('request.resolve');
        Route::get('finance/export', 'export')->middleware('throttle:12,1')->name('export');
        Route::patch('orders/{id}', 'order')->whereNumber('id')->name('order');
        Route::post('inventory/{id}/block', 'block')->whereNumber('id')->name('block');
        Route::post('settings', 'settings')->name('settings.save');
        Route::post('staff', 'staff')->name('staff.save');
        Route::get('{section}', 'section')->name('section');
        Route::post('{section}', 'save')->name('save');
    });
