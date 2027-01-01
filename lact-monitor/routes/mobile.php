<?php

use App\NativeComponents\Dashboard;
use App\NativeComponents\GpuDetail;
use App\NativeComponents\GpuList;
use App\NativeComponents\HostForm;
use App\NativeComponents\StrataMonitor;
use Illuminate\Support\Facades\Route;

Route::native('/', Dashboard::class);
Route::native('/hosts/{id}', HostForm::class);
Route::native('/hosts/{id}/strata', StrataMonitor::class);
Route::native('/hosts/{id}/gpus', GpuList::class);
Route::native('/hosts/{id}/gpus/{gpuId}', GpuDetail::class);
