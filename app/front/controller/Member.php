<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\MemberService;
use app\front\service\SiteService;
use think\Response;

class Member extends Base
{
    /** 达人入驻 / 登录页（参考站 /app/news/expert/apply） */
    public function login(): Response
    {
        return $this->renderMember('app/news/expert/apply');
    }

    public function doLogin(): Response
    {
        $result = MemberService::login(
            trim((string)$this->request->post('username', '')),
            (string)$this->request->post('password', '')
        );
        return $this->memberResult($result);
    }

    public function register(): Response
    {
        return $this->renderMember('app/news/expert/register');
    }

    public function doRegister(): Response
    {
        return $this->memberResult(MemberService::register([
            'username' => trim((string)$this->request->post('username', '')),
            'password' => (string)$this->request->post('password', ''),
            'nickname' => trim((string)$this->request->post('nickname', '')),
            'mobile'   => trim((string)$this->request->post('mobile', '')),
            'email'    => trim((string)$this->request->post('email', '')),
        ]));
    }

    public function apply(): Response
    {
        return $this->memberResult(MemberService::apply([
            'realname'    => trim((string)$this->request->post('realname', '')),
            'mobile'      => trim((string)$this->request->post('mobile', '')),
            'email'       => trim((string)$this->request->post('email', '')),
            'qq'          => trim((string)$this->request->post('qq', '')),
            'intro'       => trim((string)$this->request->post('intro', '')),
            'category_id' => (int)$this->request->post('category_id/d', 0),
        ]));
    }

    public function logout(): Response
    {
        MemberService::logout();
        return redirect('/app/news/expert/apply');
    }

    private function renderMember(string $canonical): Response
    {
        return $this->render('member/index', array_merge(
            $this->seo('达人入驻-登录', '', '', '/' . $canonical),
            [
                'headerMode' => 'plain',
                'breadcrumb' => ['首页', '达人入驻'],
                'member'     => MemberService::current(),
                'categories' => SiteService::categories(),
                'flash'      => '',
                'flashOk'    => false,
            ]
        ));
    }

    private function memberResult(array $result): Response
    {
        if ($this->request->isAjax() || str_contains((string)$this->request->header('accept', ''), 'json')) {
            return $this->json(['code' => $result['ok'] ? 1 : 0, 'msg' => $result['msg'], 'data' => $result['member']]);
        }
        return $this->render('member/index', array_merge(
            $this->seo('达人入驻-登录'),
            [
                'headerMode' => 'plain',
                'breadcrumb' => ['首页', '达人入驻'],
                'member'     => MemberService::current(),
                'categories' => SiteService::categories(),
                'flash'      => $result['msg'],
                'flashOk'    => $result['ok'],
            ]
        ));
    }
}
