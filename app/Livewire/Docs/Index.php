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

    // 目前點選的篇名 slug；為空時顯示全部符合的文章
    public ?string $selectedSlug = null;

    public function selectArticle(?string $slug): void
    {
        $this->selectedSlug = $slug;
    }

    public function updatedSearch(): void
    {
        // 關鍵字變更時重置單篇鎖定，避免搜尋結果被單一篇卡住
        $this->selectedSlug = null;
    }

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
                    'excerpt' => Str::limit(strip_tags(Str::markdown($raw)), 120),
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

    public function getVisibleArticlesProperty(): array
    {
        if (! $this->selectedSlug) {
            return $this->articles;
        }

        $matched = collect($this->articles)
            ->firstWhere('slug', $this->selectedSlug);

        // 若找不到（例如被搜尋關鍵字濾掉），則退回顯示全部符合的文章
        return $matched ? [$matched] : $this->articles;
    }

    public function render()
    {
        return view('livewire.docs.index', [
            'articles' => $this->articles,
            'visibleArticles' => $this->visibleArticles,
        ]);
    }
}