<?php
declare(strict_types=1);

namespace app\front\controller;

use think\Response;

class Error extends Base
{
    public function index(): Response
    {
        return $this->notFound('页面不存在');
    }

    public function __call($method, $args): Response
    {
        return $this->notFound('页面不存在');
    }
}
