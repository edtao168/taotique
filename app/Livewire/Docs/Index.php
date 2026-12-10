<?php

namespace App\Livewire\Docs;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('操作說明')]
class Index extends Component
{
    public string $search = '';

    /**
     * 讀取 resources/docs 下的 .md 檔案並依關鍵字過濾
     */
    public function getArticlesProperty(): array
    {
        $docsPath = resource_path('docs');

        if (! File::isDirectory($docsPath)) {
            return [];
        }

        $keyword = mb_strtolower(trim($this->search));

        return collect(File::files($docsPath))
            ->filter(fn ($file) => strtolower($file->getExtension()) === 'md')
            ->sortBy(fn ($file) => $file->getFilename())
            ->map(function ($file) {
                $raw = File::get($file->getPathname());
                $lines = preg_split('/\R/', $raw) ?: [];

                // 擷取第一個 # 標題作為篇名，其餘作為內文與章節預覽
                $title = $file->getFilenameWithoutExtension();
                foreach ($lines as $line) {
                    if (preg_match('/^#\s+(.+)$/', trim($line), $matches)) {
                        $title = trim($matches[1]);
                        break;
                    }
                }

                $headings = collect($lines)
                    ->filter(fn ($line) => preg_match('/^##\s+(.+)$/', trim($line)))
                    ->map(fn ($line) => trim(preg_replace('/^##\s+/', '', trim($line))))
                    ->values()
                    ->all();

                return [
                    'slug' => $file->getFilenameWithoutExtension(),
                    'title' => $title,
                    'headings' => $headings,
                    'excerpt' => Str::limit(strip_tags(Str::markdown($raw)), 140),
                    'html' => Str::markdown($raw),
                    'search_text' => mb_strtolower($raw),
                ];
            })
            ->filter(function ($article) use ($keyword) {
                if ($keyword === '') {
                    return true;
                }

                return str_contains(mb_strtolower($article['title']), $keyword)
                    || str_contains($article['search_text'], $keyword);
            })
            ->values()
            ->all();
    }

    public function render()
    {
        return view('livewire.docs.index', [
            'articles' => $this->articles,
        ]);
    }
}