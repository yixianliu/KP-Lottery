<?php
declare(strict_types=1);

namespace app\front\controller;

use app\BaseController;
use app\front\service\ContentService;
use app\front\service\LotteryService;
use think\Response;

/**
 * 前台原生 JSON 接口（供页面内 fetch 使用，无 Token 鉴权，均为公开只读或计数接口）
 */
class Api extends BaseController
{
    /** POST /api/news/article-views/{id} 浏览量上报 */
    public function views(string $id = ''): Response
    {
        // 参考站 URL 中的数字为原站文章号，优先按 origin_id 反查主键
        $originId  = (int)$id;
        $primaryId = 0;
        if ($originId && \app\front\service\SiteService::tableExists('fd_article')) {
            $primaryId = (int)\think\facade\Db::name('fd_article')->where('origin_id', (string)$originId)->value('id');
        }
        $articleId = $primaryId ?: $originId;
        $views     = ContentService::incrementViews($articleId);
        return json(['code' => $articleId ? 1 : 0, 'msg' => 'ok', 'data' => ['id' => $originId, 'views' => $views]]);
    }

    /** GET /api/tools/sjh?code=3d&limit=30&sissue=&eissue= 试机号数据 */
    public function toolsSjh(): Response
    {
        $code    = (string)$this->request->param('code', '3d');
        $limit   = (int)$this->request->param('limit/d', 30);
        $sissue  = (string)$this->request->param('sissue', '');
        $eissue  = (string)$this->request->param('eissue', '');
        if ($sissue !== '' && !ctype_digit($sissue)) {
            return json(['status' => 0, 'msg' => '开始期号格式有误']);
        }
        if ($eissue !== '' && !ctype_digit($eissue)) {
            return json(['status' => 0, 'msg' => '结束期号格式有误']);
        }
        return json(LotteryService::sjhData($code, $limit, $sissue, $eissue));
    }

    /** GET /api/tools/machine?code=3d&limit=30&type=kaiji 开机号/试机号模块数据 */
    public function toolsMachine(): Response
    {
        $code  = strtolower((string)$this->request->param('code', '3d'));
        $limit = (int)$this->request->param('limit/d', 30);
        $type  = (string)$this->request->param('type', 'kaiji');
        if (!isset(LotteryService::MACHINE_LOTTERIES[$code])) {
            return json(['status' => 0, 'msg' => '该彩种暂无开机号/试机号数据']);
        }
        return json(LotteryService::machineData($code, $limit, $type));
    }

    /** GET /api/lotteries/{code} 最新开奖 */
    public function lottery(string $code = '3d'): Response
    {
        $lottery = \app\front\service\SiteService::lottery($code);
        $draw    = LotteryService::latest((int)$lottery['id']);
        return json([
            'code' => 1,
            'data' => [
                'lottery' => ['code' => $lottery['code'], 'name' => $lottery['name']],
                'draw'    => $draw,
                'balls'   => $draw ? LotteryService::balls($draw, $code) : [],
            ],
        ]);
    }

    /** GET /api/news/search-suggest?q= 搜索联想 */
    public function searchSuggest(): Response
    {
        $q = trim((string)$this->request->param('q', ''));
        return json(['code' => 1, 'data' => ContentService::suggest($q)]);
    }
}
