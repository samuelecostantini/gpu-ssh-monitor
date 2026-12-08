<?php

use App\NativeComponents\GpuDetail;
use App\NativeComponents\GpuList;
use App\NativeComponents\HostForm;
use App\NativeComponents\Hosts;
use Illuminate\Support\Facades\Route;

Route::native('/', Hosts::class);
Route::native('/hosts/{id}', HostForm::class);
Route::native('/hosts/{id}/gpus', GpuList::class);
Route::native('/hosts/{id}/gpus/{gpuId}', GpuDetail::class);
