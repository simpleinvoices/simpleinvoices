<?php
/**
 * Blade view wrapper with assign(), display(), fetch() for compatibility with existing module code.
 * Template paths like "templates/default/header.blade.php" are resolved to the Blade
 * view name "templates.default.header".
 */

use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Illuminate\View\ViewException;

require_once __DIR__ . '/blade_helpers.php';
require_once __DIR__ . '/class/CurrencySignHelper.php';

class BladeView
{
    protected Factory $views;

    protected BladeCompiler $compiler;

    protected string $cachePath;

    /** @var array<string, mixed> */
    protected array $assigns = [];

    /** @var string[] View path roots for resolving template names */
    protected array $viewPaths;

    public function __construct(array $viewPaths, string $cachePath)
    {
        $this->viewPaths = $viewPaths;
        $this->cachePath = rtrim($cachePath, '/');
        if (!is_dir($this->cachePath)) {
            mkdir($this->cachePath, 0777, true);
        }
        $files          = new Filesystem();
        $this->compiler = new BladeCompiler($files, $this->cachePath);
        $engines        = new EngineResolver();
        $engines->register('blade', fn () => new CompilerEngine($this->compiler, $files));
        $this->views = new Factory($engines, new FileViewFinder($files, $viewPaths), new Dispatcher());
    }

    /**
     * Return the current assigns array (used by report cache snapshot diff).
     */
    public function getAssigns(): array
    {
        return $this->assigns;
    }

    /**
     * Store a variable for the next display/fetch.
     */
    public function assign($key, $value = null)
    {
        if (is_array($key)) {
            $this->assigns = array_merge($this->assigns, $key);
        } else {
            $this->assigns[$key] = $value;
        }
    }

    /**
     * Strip .blade.php (or legacy .tpl) suffix and convert path to Blade view name.
     * e.g. "templates/default/header.blade.php" -> "templates.default.header"
     */
    protected function pathToViewName($path)
    {
        $path = preg_replace('/\.(tpl|blade\.php)$/i', '', $path);
        $path = str_replace('\\', '/', $path);
        return str_replace('/', '.', trim($path, '/'));
    }

    /**
     * Resolve path to actual .blade.php file (check custom, then default).
     */
    protected function resolveBladePath($path)
    {
        $path = str_replace('\\', '/', ltrim($path, './'));
        $base = preg_replace('/\.(tpl|blade\.php)$/i', '', $path);
        $bladePath = $base . '.blade.php';
        foreach ($this->viewPaths as $root) {
            $root = rtrim($root, '/\\');
            $full = ($root === '.' || $root === '') ? $bladePath : $root . '/' . $bladePath;
            if (file_exists($full)) {
                return $full;
            }
        }
        return null;
    }

    /**
     * Get data array for Blade (module assigns only). Use helpers in blade_helpers.php
     * for request data, e.g. get('id'), post('name'), form_submitted().
     */
    protected function getData()
    {
        return $this->assigns;
    }

    /**
     * Render a template and output it.
     */
    public function display($path)
    {
        echo $this->fetch($path);
    }

    /**
     * Render a template and return the string.
     */
    public function fetch($path)
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, './');
        $bladePath = $this->resolveBladePath($path);
        if (!$bladePath) {
            $viewName = $this->pathToViewName($path);
            $msg = "Blade template not found: {$viewName} (looked for .blade.php from path: {$path})";
            if (function_exists('simpleInvoicesError')) {
                trigger_error($msg, E_USER_WARNING);
            }
            return '<!-- ' . htmlspecialchars($msg) . ' -->';
        }
        $viewName = $this->pathToViewName($path);
        try {
            return $this->views->make($viewName, $this->getData())->render();
        } catch (ViewException $e) {
            // Stale or invalid compiled cache (e.g. after fixing a template). Clear and retry once.
            $prev = $e->getPrevious();
            if ($prev instanceof \ParseError) {
                foreach (glob($this->cachePath . '/*.php') ?: [] as $file) {
                    @unlink($file);
                }
                return $this->views->make($viewName, $this->getData())->render();
            }
            throw $e;
        }
    }
}
