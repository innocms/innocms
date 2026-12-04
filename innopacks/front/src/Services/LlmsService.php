<?php

/**
 * Copyright (c) Since 2024 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 *
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Front\Services;

use InnoCMS\Common\Repositories\CatalogRepo;
use InnoCMS\Common\Repositories\PageRepo;

class LlmsService extends BaseService
{
    /**
     * Generate llms.txt content.
     * If custom content is set, use it directly.
     * Otherwise, auto-generate from site data.
     */
    public function generate(): string
    {
        $customContent = trim((string) system_setting('llms_custom_content', ''));
        if ($customContent !== '') {
            return $customContent;
        }

        return $this->generateDefault();
    }

    /**
     * Generate default llms.txt content (always, ignoring custom content).
     */
    public function generateDefault(): string
    {
        $lines = [];

        $siteName        = $this->settingText('store_name') ?: config('app.name');
        $metaDescription = $this->settingText('meta_description');

        $lines[] = '# '.$siteName;
        if ($metaDescription) {
            $lines[] = '> '.$metaDescription;
        }
        $lines[] = '';

        $lines[] = '## Links';
        $lines[] = '';
        $lines[] = '- [Home]('.url('/').')';
        $lines[] = '- [Sitemap XML]('.url('/sitemap.xml').')';
        $lines[] = '';

        $catalogs = CatalogRepo::getInstance()->builder(['active' => true, 'parent_id' => 0])->limit(50)->get();
        if ($catalogs->count() > 0) {
            $lines[] = '## Catalogs';
            $lines[] = '';
            foreach ($catalogs as $catalog) {
                $lines[] = '- ['.$catalog->title.']('.$catalog->url.')';
            }
            $lines[] = '';
        }

        $pages = PageRepo::getInstance()->builder(['active' => true])->get();
        if ($pages->count() > 0) {
            $lines[] = '## Pages';
            $lines[] = '';
            foreach ($pages as $page) {
                $lines[] = '- ['.$page->title.']('.$page->url.')';
            }
            $lines[] = '';
        }

        $email     = $this->settingText('email');
        $telephone = $this->settingText('telephone');
        if ($email || $telephone) {
            $lines[] = '## Contact';
            $lines[] = '';
            if ($email) {
                $lines[] = '- Email: '.$email;
            }
            if ($telephone) {
                $lines[] = '- Phone: '.$telephone;
            }
            $lines[] = '';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Write llms.txt to public directory.
     */
    public function writeFile(): void
    {
        file_put_contents(public_path('llms.txt'), "\xEF\xBB\xBF".$this->generate());
    }

    /**
     * Read a setting as plain text. Some settings are stored as
     * locale-keyed arrays; pick the current locale leaf in that case
     * so string interpolation never explodes on an array.
     */
    private function settingText(string $key): string
    {
        $value = system_setting($key, '');
        if (is_array($value)) {
            $value = $value[front_locale_code()] ?? reset($value);
        }

        return trim((string) $value);
    }
}
