<?php

namespace App\Domain\Shared\Services;

use DateTimeZone;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\LogRecord;

class JakartaRotatingLogHandler extends RotatingFileHandler
{
    public function __construct(
        string $filename,
        int $maxFiles,
        Level $level,
        ?int $filePermission = null,
    ) {
        // Monolog computes the first rotation before assigning its timezone argument.
        $this->timezone = new DateTimeZone('Asia/Jakarta');

        parent::__construct(
            $filename,
            $maxFiles,
            $level,
            filePermission: $filePermission,
            useLocking: true,
            timezone: $this->timezone,
        );

        $this->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
            datetime: $record->datetime->setTimezone($this->timezone),
        ));
    }
}
