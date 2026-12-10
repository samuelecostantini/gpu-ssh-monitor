<?php

use App\NativeComponents\GpuDetail;
use App\NativeComponents\GpuList;
use App\NativeComponents\HostForm;
use App\NativeComponents\Hosts;
use App\NativeComponents\NotificationSettings;
use Illuminate\Support\Facades\Route;

Route::native('/', Hosts::class);
Route::native('/settings', NotificationSettings::class);
Route::native('/hosts/{id}', HostForm::class);
Route::native('/hosts/{id}/gpus', GpuList::class);
Route::native('/hosts/{id}/gpus/{gpuId}', GpuDetail::class);
