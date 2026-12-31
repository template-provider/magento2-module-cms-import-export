<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;

/**
 * Translates between IDs of themes, which differ between shops, and their paths like frontend/Magento/luma.
 */
class Themes
{
    public function __construct(private readonly ThemeProviderInterface $themeProvider)
    {
    }

    public function path(int $id): ?string
    {
        $theme = $this->themeProvider->getThemeById($id);

        return $this->id($theme) === $id ? $theme->getFullPath() : null;
    }

    /**
     * @param null|string $path not known in archives before version 3.0, which only have the ID
     *
     * @return null|int null if this shop does not have the theme
     */
    public function idFor(?string $path, int $id): ?int
    {
        return $this->id(null === $path
            ? $this->themeProvider->getThemeById($id)
            : $this->themeProvider->getThemeByFullPath($path));
    }

    private function id(?ThemeInterface $theme): ?int
    {
        $id = (int) $theme?->getId();

        return 0 === $id ? null : $id;
    }
}
