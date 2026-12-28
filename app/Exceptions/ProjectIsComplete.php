<?php

namespace App\Exceptions;

use App\Models\Project;
use RuntimeException;

/** What was used for a complete project can't change anymore. The message is shown to the person who tried it. */
class ProjectIsComplete extends RuntimeException
{
    public function __construct(Project $project)
    {
        parent::__construct("The project \"{$project->name}\" is complete. Change its status first.");
    }
}
