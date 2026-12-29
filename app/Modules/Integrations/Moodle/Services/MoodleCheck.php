<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Integrations\Moodle\Data\ExportFormat;
use PDOException;
use RuntimeException;

/** Looks at the live Moodle before anybody imports from it. */
class MoodleCheck
{
    private const array SETTINGS = ['MOODLE_DB_HOST' => 'database.connections.moodle.host', 'MOODLE_DB_DATABASE' => 'database.connections.moodle.database', 'MOODLE_DB_USERNAME' => 'database.connections.moodle.username', 'MOODLE_DATA_PATH' => 'moodle.data_path'];

    public function __construct(private readonly MoodleSource $moodle) {}

    /** @return list<string> settings of the server that are missing */
    public function missing(): array
    {
        return array_keys(array_filter(self::SETTINGS, fn (string $key): bool => blank(config($key))));
    }

    /** @return array{problem: ?string, facts: array<string, int>} */
    public function run(): array
    {
        if ($this->missing() !== []) {
            return ['problem' => 'These settings are missing on the server: '.implode(', ', $this->missing()).'.', 'facts' => []];
        }

        try {
            $this->moodle->open();
            $facts = array_map($this->moodle->number(...), ExportFormat::FACTS);
            $problem = is_dir(rtrim((string) config('moodle.data_path'), '/\\').'/filedir') ? $this->files() : 'The database answers, but the LMS cannot open the folder "filedir" in MOODLE_DATA_PATH. Videos and documents come from there.';

            return ['problem' => $problem, 'facts' => $facts];
        } catch (PDOException $e) {
            report($e);

            // The message of the database names accounts and addresses.
            return ['problem' => 'The database of Moodle does not answer, or refuses the user name, password or a table. Check the MOODLE_DB_ settings and the firewall. The log of the LMS has the details.', 'facts' => []];
        } catch (RuntimeException $e) {
            return ['problem' => $e->getMessage(), 'facts' => []];
        } finally {
            $this->moodle->close();
        }
    }

    /** One file stands for all; the import checks each of them. */
    private function files(): ?string
    {
        $file = $this->moodle->table('files')->where('component', 'mod_resource')->where('filearea', 'content')->where('filesize', '>', 0)->orderByDesc('id')->first(['contenthash', 'filename']);

        if ($file !== null) {
            $this->moodle->path($file);
        }

        return null;
    }
}
