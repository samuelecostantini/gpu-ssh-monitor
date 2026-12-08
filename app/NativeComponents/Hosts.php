<?php

namespace App\NativeComponents;

use App\Models\Host;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;

/**
 * The home screen: the list of configured SSH hosts.
 */
class Hosts extends NativeComponent
{
    public function editHost(int $id): void
    {
        $this->navigate('/hosts/'.$id);
    }

    public function remove(int $id): void
    {
        Host::whereKey($id)->delete();
    }

    public function render(): View
    {
        return view('native.hosts', [
            'hosts' => Host::orderBy('name')->get(),
        ]);
    }
}
