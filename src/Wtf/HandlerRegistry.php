<?php
// src/Wtf/HandlerRegistry.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Central registry mapping handler_key (string, stored in
// wtf_run_steps.handler_key) to a StepHandlerInterface instance.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf;

use App\Wtf\Handlers\ManualHandler;
use App\Wtf\Handlers\NoopDelayHandler;
use App\Wtf\Handlers\SchedulerTaskHandler;
use App\Wtf\Handlers\WrishRunHandler;
use App\Wtf\Handlers\SqlishRunHandler;
use App\Wtf\Handlers\SplashRunHandler;
use App\Wtf\Handlers\SubWorkflowHandler;
use App\Wtf\Handlers\ContinuityIngestHandler;
use App\Wtf\Handlers\SwarmishRunHandler;
use App\Wtf\Handlers\AgentishRunHandler;
use App\Wtf\Handlers\MdDocHandler;
use App\Wtf\Handlers\FrameBatchHandler;
use App\Wtf\Handlers\ComicPublishHandler;
use App\Wtf\Handlers\NarseqPdfHandler;

require_once __DIR__ . '/Handlers/NarseqPdfHandler.php';

class HandlerRegistry
{
    /** @var array<string, StepHandlerInterface> */
    private array $handlers = [];

    public function __construct()
    {
        $this->register('manual', new ManualHandler());
        $this->register('noop_delay', new NoopDelayHandler());
        $this->register('scheduler_task', new SchedulerTaskHandler());
        $this->register('wrish_run', new WrishRunHandler());
        $this->register('sqlish_run', new SqlishRunHandler());
        $this->register('splash_run', new SplashRunHandler());
        $this->register('sub_workflow', new SubWorkflowHandler());
        $this->register('continuity_ingest', new ContinuityIngestHandler());
        $this->register('swarmish_run', new SwarmishRunHandler());
        $this->register('agentish_run', new AgentishRunHandler());
        $this->register('md_doc', new MdDocHandler());
        $this->register('frame_batch', new FrameBatchHandler());
        $this->register('comic_publish', new ComicPublishHandler());
        $this->register('narseq_pdf', new NarseqPdfHandler());
    }

    public function register(string $key, StepHandlerInterface $handler): void
    {
        $this->handlers[$key] = $handler;
    }

    public function has(string $key): bool
    {
        return isset($this->handlers[$key]);
    }

    public function resolve(string $key): StepHandlerInterface
    {
        if (!isset($this->handlers[$key])) {
            throw new \RuntimeException("WTF: no handler registered for handler_key '{$key}'.");
        }
        return $this->handlers[$key];
    }

    public function availableKeys(): array
    {
        return array_keys($this->handlers);
    }
}
