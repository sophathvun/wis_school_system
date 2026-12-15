<?php

namespace App\Console\Commands;

use App\Support\StudentRemarks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class CleanStudentAutoRemarks extends Command
{
    protected $signature = 'students:clean-auto-remarks {--apply : Remove recognized generated import notes after making a private backup}';
    protected $description = 'Preview or clean generated import-review notes from Student Remarks, preserving staff text';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $stream = null;
        $backup = null;
        $count = 0;
        $samples = [];
        try {
            if ($apply) {
                if (DB::getDriverName() === 'mysql') {
                    $table = collect(\Illuminate\Support\Facades\Schema::getTables())->firstWhere('name', 'tb_student');
                    if (strtolower($table['engine'] ?? '') !== 'innodb') throw new \RuntimeException('Student Remarks cleanup requires an InnoDB student table.');
                }
                $backup = 'student-remarks-cleanup/'.Str::uuid().'.jsonl';
                if (!Storage::disk('local')->put($backup, '', 'private')) throw new \RuntimeException('Could not create the recovery backup.');
                $stream = fopen(Storage::disk('local')->path($backup), 'ab');
                if (!$stream) throw new \RuntimeException('Could not open the recovery backup.');
            }
            DB::transaction(function () use ($apply, $stream, &$count, &$samples) {
                $query = DB::table('tb_student')->where('remarks', 'like', '%Registrar review%')->select(['id', 'student_id', 'remarks']);
                if ($apply) $query->lockForUpdate();
                $query->chunkById(100, function ($students) use ($apply, $stream, &$count, &$samples) {
                    $changes = [];
                    foreach ($students as $student) {
                        $clean = StudentRemarks::userText($student->remarks);
                        if ($clean === $student->remarks) continue;
                        if (count($samples) < 10) $samples[] = [$student->student_id, $clean === null ? 'Blank' : 'Staff remark retained'];
                        $changes[] = [$student, $clean];
                        if ($apply) {
                            $line = json_encode(['database' => DB::connection()->getDatabaseName(), 'id' => $student->id, 'student_id' => $student->student_id,
                                'before' => $student->remarks, 'after' => $clean, 'prepared_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                            if (fwrite($stream, $line) !== strlen($line)) throw new \RuntimeException('Could not write the recovery backup.');
                        }
                    }
                    if ($apply && !fflush($stream)) throw new \RuntimeException('Could not flush the recovery backup.');
                    foreach ($changes as [$student, $clean]) {
                        if ($apply && DB::table('tb_student')->where('id', $student->id)->where('remarks', $student->remarks)->update(['remarks' => $clean]) !== 1) {
                            throw new \RuntimeException('A student remark changed concurrently.');
                        }
                        $count++;
                    }
                });
            });
            $this->table(['Student ID', 'Result'], $samples);
            $this->info($count.' student remark(s) '.($apply ? 'cleaned.' : 'would be cleaned. Preview only; no data changed.'));
            if ($backup) $this->line('Private recovery backup: '.Storage::disk('local')->path($backup));
            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());
            $this->warn('Database changes were not committed.');
            return self::FAILURE;
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }
}
