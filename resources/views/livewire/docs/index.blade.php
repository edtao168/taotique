<div class="max-w-5xl mx-auto space-y-6 p-4 bg-base-100 text-base-content">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">系統操作說明</h1>
            <p class="text-sm text-base-content/70">以模組為主題整理，支援關鍵字即時篩選。</p>
        </div>

        <div class="w-full sm:w-80">
            <input
                type="text"
                wire:model.live.debounce.250ms="search"
                placeholder="搜尋關鍵字（例如：採購、匯率、盤虧）..."
                class="input input-bordered w-full bg-base-100 text-base-content"
            />
        </div>
    </div>

    @if (count($articles) === 0)
        <x-card class="bg-base-100 border border-base-300 text-center py-8">
            <p class="text-base-content/70">找不到符合「{{ $search }}」的操作說明。</p>
        </x-card>
    @else
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="md:col-span-1 space-y-2">
                @foreach ($articles as $article)
                    <a
                        href="#doc-{{ $article['slug'] }}"
                        class="block p-3 rounded-lg bg-base-200 hover:bg-base-300 border border-base-300 transition"
                    >
                        <div class="font-semibold">{{ $article['title'] }}</div>
                        <p class="text-xs text-base-content/60 mt-1">{{ $article['excerpt'] }}</p>
                    </a>
                @endforeach
            </div>

            <div class="md:col-span-2 space-y-6">
                @foreach ($articles as $article)
                    <x-card
                        id="doc-{{ $article['slug'] }}"
                        :title="$article['title']"
                        class="bg-base-100 shadow-sm border border-base-300"
                        separator
                    >
                        @if (! empty($article['headings']))
                            <div class="flex flex-wrap gap-2 mb-4">
                                @foreach ($article['headings'] as $heading)
                                    <span class="badge badge-outline border-base-300 text-base-content/70">
                                        {{ $heading }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        <div class="prose max-w-none text-base-content">
                            {!! $article['html'] !!}
                        </div>
                    </x-card>
                @endforeach
            </div>
        </div>
    @endif
</div>