<?php

declare(strict_types=1);

namespace App\Web\Page;

use App\Shared\ApplicationParams;
use App\Shared\Http\Body;
use App\User\AuthService;
use HttpSoft\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Http\Header;
use Yiisoft\Router\UrlGeneratorInterface;

use function dirname;
use function filemtime;
use function htmlspecialchars;

/**
 * 页面壳渲染器。
 *
 * 输出自包含 HTML（引入本地化的 Vue3 + Element Plus，挂载点 #app），
 * 并把 CSRF token、当前用户注入到 window.__APP__ 供前端 JS 使用。
 * 前端逻辑放在 public/static/app/*.js，页面本身不含业务逻辑。
 */
final readonly class PageRenderer
{
    public function __construct(
        private CsrfTokenInterface $csrfToken,
        private AuthService $auth,
        private ApplicationParams $appParams,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    /**
     * @param non-empty-string $title 页面标题
     * @param non-empty-string $script 前端脚本文件名（位于 /static/app/）
     */
    public function render(string $title, string $script): ResponseInterface
    {
        // 页面壳只用当前用户做初始渲染提示；解析失败（如会话/数据库异常）时按未登录处理，
        // 真正的鉴权由各 API 接口负责，页面不应因此 500。
        try {
            $user = $this->auth->currentUser();
        } catch (\Throwable) {
            $user = null;
        }

        $bootstrap = json_encode(
            [
                'csrfToken' => $this->csrfToken->getValue(),
                'user' => $user?->toArray(),
                'urls' => [
                    'login' => $this->urlGenerator->generate('page.login'),
                    'users' => $this->urlGenerator->generate('page.users'),
                    'suppliers' => $this->urlGenerator->generate('page.suppliers'),
                    'menus' => $this->urlGenerator->generate('page.menus'),
                    'profile' => $this->urlGenerator->generate('page.profile'),
                    'ordering' => $this->urlGenerator->generate('page.ordering'),
                    'orders' => $this->urlGenerator->generate('page.orders'),
                    'summary' => $this->urlGenerator->generate('page.summary'),
                    'logs' => $this->urlGenerator->generate('page.logs'),
                ],
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        $appName = htmlspecialchars($this->appParams->name, ENT_QUOTES, 'UTF-8');
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $assetRoot = dirname(__DIR__, 3) . '/public/static/app/';
        $cssVersion = filemtime($assetRoot . 'app.css') ?: 1;
        $commonVersion = filemtime($assetRoot . 'common.js') ?: 1;
        $pageVersion = filemtime($assetRoot . $script . '.js') ?: 1;

        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="zh-CN">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
                <meta name="theme-color" content="#fff8f3">
                <title>{$safeTitle} - {$appName}</title>
                <link rel="icon" href="/favicon.svg" type="image/svg+xml">
                <link rel="stylesheet" href="/static/vendor/element-plus/index.css">
                <link rel="stylesheet" href="/static/app/app.css?v={$cssVersion}">
            </head>
            <body data-page="{$script}">
                <div id="app" data-page="{$script}"></div>
                <script>window.__APP__ = {$bootstrap};</script>
                <script src="/static/vendor/vue/vue.global.prod.js"></script>
                <script src="/static/vendor/element-plus/index.full.min.js"></script>
                <script src="/static/vendor/element-plus/icons-vue.min.js"></script>
                <script src="/static/vendor/element-plus/zh-cn.min.js"></script>
                <script src="/static/app/common.js?v={$commonVersion}"></script>
                <script src="/static/app/{$script}.js?v={$pageVersion}"></script>
            </body>
            </html>
            HTML;

        $response = new Response();

        return $response
            ->withHeader(Header::CONTENT_TYPE, 'text/html; charset=utf-8')
            // 页面里内嵌了与会话绑定的 CSRF token，禁止缓存：
            // 命中缓存的旧页面会带着已失效的 token 提交，导致 422「页面已过期」。
            ->withHeader(Header::CACHE_CONTROL, 'no-store')
            ->withBody(Body::create($html));
    }
}
