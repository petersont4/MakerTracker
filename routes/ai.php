<?php

use App\Http\Middleware\AllowClaude;
use App\Mcp\MakerTrackerServer;
use Laravel\Mcp\Facades\Mcp;

// What Claude connects to. The tools it can use are in App\Mcp.
Mcp::web('/mcp', MakerTrackerServer::class)->middleware(AllowClaude::class);
