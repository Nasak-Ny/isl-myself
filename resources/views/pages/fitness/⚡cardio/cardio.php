<?php

use App\Livewire\CardioPage;
use App\Models\CardioActivity;
use App\Support\FeatureRegistry;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Cardio')] class extends CardioPage
{
    #[Locked]
    public bool $openShortcut = false;

    public function mount(): void
    {
        parent::mount();
        $this->openShortcut = request()->query('action') === 'log'
            && Gate::allows('create', CardioActivity::class)
            && isset(app(FeatureRegistry::class)->visibleTo($this->owner())[FeatureRegistry::CARDIO]);
    }

    public function newActivity(): void
    {
        $this->openShortcut = false;
        parent::newActivity();
    }
};
