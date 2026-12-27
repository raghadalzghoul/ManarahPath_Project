<?php

namespace App\Services\Resume;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Turns a structured CV (resume_versions.content) into an ATS-friendly PDF.
 * ATS-friendly on purpose: one column, real text (not an image), a standard font, simple headings,
 * no icons or photos. It keeps the candidate's own section headings and order.
 * Package: composer require dompdf/dompdf
 */
class ResumePdf
{
    private const DEFAULT_ORDER = ['summary', 'skills', 'experience', 'projects', 'education', 'certifications', 'extra'];

    private const DEFAULT_HEADING = [
        'summary' => 'SUMMARY',
        'skills' => 'SKILLS',
        'experience' => 'EXPERIENCE',
        'projects' => 'PROJECTS',
        'education' => 'EDUCATION',
        'certifications' => 'CERTIFICATIONS',
    ];

    /** @return string the PDF file's bytes */
    public function render(array $cv): string
    {
        $options = new Options;
        $options->set('defaultFont', 'Helvetica');
        $options->set('isRemoteEnabled', false); // never fetch anything from the internet
        $options->set('isPhpEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($cv), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function html(array $cv): string
    {
        $header = $cv['header'] ?? [];
        $order = array_unique(array_merge($cv['order'] ?? [], self::DEFAULT_ORDER));

        $body = '';
        foreach ($order as $key) {
            $method = 'section'.ucfirst($key);
            if (method_exists($this, $method)) {
                $body .= $this->{$method}($cv, $this->heading($cv, $key));
            }
        }

        $contact = implode(' | ', array_map(fn ($value) => $this->e($value), array_filter([
            $header['phone'] ?? '', $header['email'] ?? '', $header['location'] ?? '',
        ])));

        // The header shows the full address (as the candidate writes it on their CV).
        $links = implode(' &nbsp;|&nbsp; ', array_map(
            fn ($link) => $this->link($link['url'], $link['url']),
            array_filter($header['links'] ?? [], fn ($link) => ! empty($link['url']))
        ));

        $name = $this->e($header['name'] ?? '');
        $headline = ! empty($header['headline']) ? '<div class="headline">'.$this->e($header['headline']).'</div>' : '';
        $contact = $contact ? "<div class=\"contact\">{$contact}</div>" : '';
        $links = $links ? "<div class=\"contact\">{$links}</div>" : '';

        return <<<HTML
        <!doctype html>
        <html lang="en"><head><meta charset="utf-8"><title>{$name}</title>
        <style>
            @page { margin: 34px 42px; }
            body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5pt; line-height: 1.32; color: #111; }
            a { color: #1a4f8b; text-decoration: none; }
            .head { text-align: center; margin-bottom: 6px; }
            .name { font-size: 19pt; font-weight: bold; }
            .headline { font-size: 11pt; font-weight: bold; margin-top: 2px; }
            .contact { font-size: 9.5pt; margin-top: 2px; }
            h2 { font-size: 10.5pt; font-weight: bold; letter-spacing: 0.6px; text-transform: uppercase;
                 border-bottom: 1px solid #111; padding-bottom: 2px; margin: 12px 0 5px; }
            p { margin: 0 0 3px; }
            table.line { width: 100%; border-collapse: collapse; margin-top: 5px; }
            table.line td { padding: 0; vertical-align: top; }
            td.when { text-align: right; white-space: nowrap; padding-left: 10px; }
            .sub { font-size: 9.5pt; color: #333; }
            ul { margin: 2px 0 0 0; padding-left: 16px; }
            li { margin: 0 0 2px; }
        </style></head>
        <body>
            <div class="head"><div class="name">{$name}</div>{$headline}{$contact}{$links}</div>
            {$body}
        </body></html>
        HTML;
    }

    private function sectionSummary(array $cv, string $heading): string
    {
        return empty($cv['summary']) ? '' : $this->h2($heading).'<p>'.$this->e($cv['summary']).'</p>';
    }

    private function sectionSkills(array $cv, string $heading): string
    {
        $rows = '';
        foreach ($cv['skills'] ?? [] as $group) {
            $items = $this->e(implode(', ', $group['items'] ?? []));
            $label = ! empty($group['group']) ? '<b>'.$this->e($group['group']).':</b> ' : '';
            $rows .= "<p>{$label}{$items}</p>";
        }

        return $rows ? $this->h2($heading).$rows : '';
    }

    private function sectionExperience(array $cv, string $heading): string
    {
        $html = '';
        foreach ($cv['experience'] ?? [] as $job) {
            $title = $this->e(implode(' - ', array_filter([$job['role'] ?? '', $job['company'] ?? ''])));
            $html .= $this->line("<b>{$title}</b>", $this->dates($job['start'] ?? '', $job['end'] ?? ''));
            $html .= $this->sub($job['location'] ?? '');
            $html .= $this->bullets($job['bullets'] ?? []);
        }

        return $html ? $this->h2($heading).$html : '';
    }

    private function sectionProjects(array $cv, string $heading): string
    {
        $html = '';
        foreach ($cv['projects'] ?? [] as $project) {
            // Older versions had one "link"; the new shape is links [{label, url}].
            $links = $project['links'] ?? (! empty($project['link']) ? [['label' => 'Link', 'url' => $project['link']]] : []);
            $title = '<b>'.$this->e($project['name'] ?? '').'</b>';
            foreach ($links as $link) {
                if (! empty($link['url'])) {
                    // Projects show the candidate's word ("GitHub") as a clickable link.
                    $title .= ' &nbsp;|&nbsp; '.$this->link($link['url'], ($link['label'] ?? '') ?: 'Link');
                }
            }

            $html .= $this->line($title, '');
            $html .= $this->sub(implode(' · ', $project['stack'] ?? []));
            $html .= $this->bullets($project['bullets'] ?? []);
        }

        return $html ? $this->h2($heading).$html : '';
    }

    private function sectionEducation(array $cv, string $heading): string
    {
        $html = '';
        foreach ($cv['education'] ?? [] as $item) {
            $title = $this->e(implode(' - ', array_filter([$item['degree'] ?? '', $item['school'] ?? ''])));
            $html .= $this->line("<b>{$title}</b>", $this->dates($item['start'] ?? '', $item['end'] ?? ''));
            $html .= $this->bullets($item['details'] ?? []);
        }

        return $html ? $this->h2($heading).$html : '';
    }

    private function sectionCertifications(array $cv, string $heading): string
    {
        $items = array_map(
            fn ($item) => implode(' - ', array_filter([$item['name'] ?? '', $item['issuer'] ?? '', $item['year'] ?? ''])),
            $cv['certifications'] ?? []
        );

        return array_filter($items) ? $this->h2($heading).$this->bullets($items) : '';
    }

    private function sectionExtra(array $cv, string $heading): string
    {
        $html = '';
        foreach ($cv['extra'] ?? [] as $block) {
            if (! empty($block['items'])) {
                $html .= $this->h2($block['title'] ?? '').$this->bullets($block['items']);
            }
        }

        return $html;
    }

    private function heading(array $cv, string $key): string
    {
        return ($cv['headings'][$key] ?? '') ?: (self::DEFAULT_HEADING[$key] ?? '');
    }

    private function h2(string $text): string
    {
        return '<h2>'.$this->e($text).'</h2>';
    }

    /** "Title ........ Dates" on one line (a table: dompdf has no flexbox). */
    private function line(string $leftHtml, string $right): string
    {
        $right = $right ? '<td class="when">'.$this->e($right).'</td>' : '';

        return "<table class=\"line\"><tr><td>{$leftHtml}</td>{$right}</tr></table>";
    }

    private function sub(string $text): string
    {
        return $text === '' ? '' : '<div class="sub">'.$this->e($text).'</div>';
    }

    private function bullets(array $items): string
    {
        $items = array_filter(array_map('trim', $items));

        return $items ? '<ul>'.implode('', array_map(fn ($item) => '<li>'.$this->e($item).'</li>', $items)).'</ul>' : '';
    }

    private function dates(string $start, string $end): string
    {
        return implode(' - ', array_filter([$start, $end]));
    }

    /** Only http(s) and mailto links become clickable. */
    private function link(string $url, string $label): string
    {
        $label = $this->e($label);

        return preg_match('#^(https?://|mailto:)#i', $url)
            ? '<a href="'.$this->e($url).'">'.$label.'</a>'
            : $label;
    }

    private function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
