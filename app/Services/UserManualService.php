<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\Inline\AbstractStringContainer;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * The user manual (/manual): which sections a user may read, their rendered HTML, and the
 * navbar link that opens the section for the page the user is on.
 *
 * Sections are listed in config/manual.php; each is one Markdown file in resources/manual.
 * Rendering is cached per file version, so only the permission filter runs on each request.
 */
class UserManualService
{
    /**
     * Part of the cache key: bump it whenever renderMarkdown() changes its output (or after a
     * league/commonmark upgrade), because deploys do not clear the cache.
     */
    private const RENDER_VERSION = 1;

    /**
     * @param  list<array{id: string, title: string, icon: string, file: string, audience: string, routes: list<string>}>  $sections
     */
    public function __construct(
        private readonly array $sections,
        private readonly string $directory,
    ) {}

    /**
     * Audiences the signed-in user may read (see config/manual.php).
     *
     * @return list<string>
     */
    private function audiencesFor(Request $request): array
    {
        if (! $request->user()) {
            return [];
        }

        return array_keys(array_filter([
            'all' => true,
            // Not tied to the freeze: users may read how to create budgets before the system reopens.
            'editor' => ! BudgetRoleService::isViewOnlyUser($request),
            'dashboard' => BudgetRoleService::canAccessDashboard($request),
            'gl_actual_template' => BudgetRoleService::canAccessGlActualTemplate($request),
            'admin' => BudgetRoleService::isPrivilegedUser($request),
        ]));
    }

    /**
     * The sections the user may read, in manual order, each with its rendered HTML and its
     * level-2 headings for the table of contents.
     *
     * @return list<array{id: string, title: string, icon: string, html: string, headings: list<array{id: string, text: string}>}>
     */
    public function sectionsFor(Request $request): array
    {
        $audiences = $this->audiencesFor($request);
        $visible = [];
        foreach ($this->sections as $section) {
            if (in_array($section['audience'], $audiences, true)) {
                $visible[] = [
                    'id' => $section['id'],
                    'title' => $section['title'],
                    'icon' => $section['icon'],
                ] + $this->render($section);
            }
        }

        return $visible;
    }

    /**
     * Link for the navbar button: the manual, opened at the section that covers the current page
     * when the user may read it.
     */
    public function urlFor(Request $request): string
    {
        $url = route('user_manual');
        $routeName = $request->route()?->getName();
        if ($routeName === null) {
            return $url;
        }

        $audiences = null;
        foreach ($this->sections as $section) {
            if (in_array($routeName, $section['routes'], true)) {
                $audiences ??= $this->audiencesFor($request);
                if (in_array($section['audience'], $audiences, true)) {
                    return $url.'#'.$section['id'];
                }
            }
        }

        return $url;
    }

    /**
     * Rendered HTML and level-2 headings of one section, cached until its file changes.
     *
     * @param  array{id: string, file: string}  $section
     * @return array{html: string, headings: list<array{id: string, text: string}>}
     */
    public function render(array $section): array
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.$section['file'];
        if (! is_file($path)) {
            throw new \RuntimeException("Manual section file not found: {$section['file']}");
        }
        $version = filemtime($path);

        return Cache::rememberForever(
            'manual:v'.self::RENDER_VERSION.":{$section['id']}:{$version}",
            fn () => $this->renderMarkdown($section['id'], (string) file_get_contents($path)),
        );
    }

    /** @return array{html: string, headings: list<array{id: string, text: string}>} */
    private function renderMarkdown(string $sectionId, string $markdown): array
    {
        $environment = new Environment([
            // The files are ours, but keep the page safe even if someone pastes HTML or a script link.
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            // Sub-heading anchors are "{section id}-{slug}", so they stay unique across sections.
            'heading_permalink' => [
                'id_prefix' => $sectionId,
                'fragment_prefix' => $sectionId,
                'apply_id_to_heading' => true,
                'min_heading_level' => 2,
                'max_heading_level' => 3,
                'insert' => 'after',
                'symbol' => '#',
                'title' => 'ลิงก์มาที่หัวข้อนี้',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);

        $document = (new MarkdownParser($environment))->parse($markdown);

        $headings = [];
        foreach ($document->iterator(NodeIterator::FLAG_BLOCKS_ONLY) as $node) {
            if ($node instanceof Heading) {
                if ($node->getLevel() === 2) {
                    $headings[] = ['id' => (string) $node->data->get('attributes/id'), 'text' => $this->plainText($node)];
                }
                // The section card holds the page's <h2>, so the file's "##" headings render as <h3>.
                $node->setLevel(min(6, $node->getLevel() + 1));
            } elseif ($node instanceof BlockQuote) {
                $node->data->append('attributes/class', $this->isTip($node) ? 'manual-tip' : 'manual-caution');
            }
        }

        return [
            'html' => (string) (new HtmlRenderer($environment))->renderDocument($document),
            'headings' => $headings,
        ];
    }

    /** A quote that opens with "**เคล็ดลับ**" is a tip box; any other quote is a caution box. */
    private function isTip(BlockQuote $quote): bool
    {
        $label = $quote->firstChild()?->firstChild();

        return $label instanceof Strong && str_starts_with($this->plainText($label), 'เคล็ดลับ');
    }

    private function plainText(Node $container): string
    {
        $text = '';
        foreach ($container->iterator() as $node) {
            if ($node instanceof AbstractStringContainer) {
                $text .= $node->getLiteral();
            }
        }

        return trim($text);
    }
}
