<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Backend;

use Magento\Framework\App\Config\Value;

/**
 * Backend model that normalises a URL config value before it is saved by trimming
 * surrounding whitespace and any trailing slash(es). This keeps stored URLs like
 * the API URL free of a trailing "/", so downstream concatenation (e.g. base . '/v1/...')
 * never produces a double slash.
 */
class TrimTrailingSlash extends Value
{
    /**
     * Trim whitespace and trailing slashes from the value before persisting.
     *
     * @return $this
     */
    public function beforeSave()
    {
        $value = $this->getValue();

        if (is_string($value) && $value !== '') {
            $this->setValue(rtrim(trim($value), '/'));
        }

        return parent::beforeSave();
    }
}
