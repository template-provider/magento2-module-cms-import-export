<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * The value is the name of the list in the archive.
 */
enum EntryType: string
{
    case Page = 'pages';
    case Block = 'blocks';

    /**
     * The fields that belong into an archive. Everything else in an archive is ignored.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Page => [
                'identifier',
                'title',
                'page_layout',
                'meta_title',
                'meta_keywords',
                'meta_description',
                'content_heading',
                'content',
                'sort_order',
                'layout_update_xml',
                'custom_theme',
                'custom_root_template',
                'custom_layout_update_xml',
                'custom_theme_from',
                'custom_theme_to',
                'is_active',
            ],
            self::Block => ['identifier', 'title', 'content', 'is_active'],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Page => 'Page',
            self::Block => 'Block',
        };
    }
}
