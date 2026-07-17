<?php

declare(strict_types=1);

namespace Inpost\VonHalsky\Logger\Handler;

use Magento\Framework\Logger\Handler\Base;
use Monolog\Logger;

class Debug extends Base
{
    protected $loggerType = Logger::DEBUG;

    protected $fileName = '/var/log/inpost_debug.log';
}
