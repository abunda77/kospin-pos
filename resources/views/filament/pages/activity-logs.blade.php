<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach ($this->summary() as $stat)
            <x-filament::section>
                <div class="flex flex-col gap-1">
                    <span class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        {{ $stat['label'] }}
                    </span>
                    <span class="text-2xl font-semibold text-gray-950 dark:text-white">
                        {{ number_format($stat['value'], 0, ',', '.') }}
                    </span>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
