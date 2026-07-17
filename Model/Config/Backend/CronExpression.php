<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\ValidatorException;

/**
 * Backend model for cron expression validation
 */
class CronExpression extends Value
{
    /**
     * Validate cron expression before saving
     *
     * @return $this
     * @throws ValidatorException
     */
    public function beforeSave()
    {
        $value = $this->getValue();
        
        if ($value && !$this->isValidCronExpression($value)) {
            throw new ValidatorException(__('Invalid cron expression format. Please use format: * * * * * (minute hour day month dayofweek)'));
        }
        
        return parent::beforeSave();
    }

    /**
     * Validate cron expression format
     *
     * @param string $expression
     * @return bool
     */
    private function isValidCronExpression(string $expression): bool
    {
        // Remove extra spaces and trim
        $expression = trim((string) preg_replace('/\s+/', ' ', $expression));
        
        // Split into parts
        $parts = explode(' ', $expression);
        
        // Must have exactly 5 parts
        if (count($parts) !== 5) {
            return false;
        }
        
        // Validate each part
        $validators = [
            0 => $this->getMinuteValidator(),      // minute (0-59)
            1 => $this->getHourValidator(),        // hour (0-23)
            2 => $this->getDayValidator(),         // day of month (1-31)
            3 => $this->getMonthValidator(),       // month (1-12)
            4 => $this->getDayOfWeekValidator()    // day of week (0-7)
        ];
        
        foreach ($parts as $index => $part) {
            if (!$this->validatePart($part, $validators[$index])) {
                return false;
            }
        }
        
        return true;
    }

    /**
     * Validate single cron expression part
     *
     * @param string $part
     * @param array $validator
     * @return bool
     */
    private function validatePart(string $part, array $validator): bool
    {
        $min = $validator['min'];
        $max = $validator['max'];
        
        // Wildcard
        if ($part === '*') {
            return true;
        }
        
        // Step values (*/n)
        if (preg_match('/^\*\/(\d+)$/', $part, $matches)) {
            $step = (int)$matches[1];
            return $step > 0 && $step <= ($max - $min);
        }
        
        // Range (n-m) or range with step (n-m/s)
        if (preg_match('/^(\d+)-(\d+)(\/(\d+))?$/', $part, $matches)) {
            $start = (int)$matches[1];
            $end = (int)$matches[2];
            $step = isset($matches[4]) ? (int)$matches[4] : 1;
            
            return $start >= $min && $start <= $max &&
                   $end >= $min && $end <= $max &&
                   $start <= $end &&
                   $step > 0;
        }
        
        // List of values (n,m,o)
        if (str_contains($part, ',')) {
            $values = explode(',', $part);
            foreach ($values as $value) {
                if (!$this->validatePart(trim($value), $validator)) {
                    return false;
                }
            }
            return true;
        }
        
        // Single number
        if (is_numeric($part)) {
            $num = (int)$part;
            return $num >= $min && $num <= $max;
        }
        
        return false;
    }

    /**
     * Get minute validator (0-59)
     *
     * @return array
     */
    private function getMinuteValidator(): array
    {
        return ['min' => 0, 'max' => 59];
    }

    /**
     * Get hour validator (0-23)
     *
     * @return array
     */
    private function getHourValidator(): array
    {
        return ['min' => 0, 'max' => 23];
    }

    /**
     * Get day validator (1-31)
     *
     * @return array
     */
    private function getDayValidator(): array
    {
        return ['min' => 1, 'max' => 31];
    }

    /**
     * Get month validator (1-12)
     *
     * @return array
     */
    private function getMonthValidator(): array
    {
        return ['min' => 1, 'max' => 12];
    }

    /**
     * Get day of week validator (0-7, where 0 and 7 are Sunday)
     *
     * @return array
     */
    private function getDayOfWeekValidator(): array
    {
        return ['min' => 0, 'max' => 7];
    }
}
