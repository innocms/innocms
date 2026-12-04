<?php
/**
 * Copyright (c) Since 2024 InnoCMS - All Rights Reserved
 *
 * @link       https://www.innocms.com
 * @author     InnoCMS <team@innoshop.com>
 * @license    https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace InnoCMS\Restapi\PanelApiControllers;

use Exception;
use Illuminate\Http\Request;
use InnoCMS\Common\Repositories\SettingRepo;
use InnoCMS\Front\Services\LlmsService;
use InnoCMS\Front\Services\RobotsService;
use InnoCMS\Restapi\FrontApiControllers\BaseController;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

#[Group('Panel - Settings')]
class SettingController extends BaseController
{
    #[Endpoint('Get all settings grouped')]
    public function index(): mixed
    {
        try {
            $settings = SettingRepo::getInstance()->groupedSettings();

            return read_json_success($settings);
        } catch (Exception $e) {
            return json_fail($e->getMessage());
        }
    }

    #[Endpoint('Update settings')]
    public function update(Request $request): mixed
    {
        try {
            $settings = $request->all();
            SettingRepo::getInstance()->updateValues($settings);

            // Regenerate environment-specific static files so API-driven saves
            // stay consistent with panel UI saves (robots.txt / llms.txt embed
            // absolute URLs of the current environment). load_settings()
            // early-returns once config('inno') is set, so reset the
            // in-memory segment to force a fresh DB read.
            config(['inno' => null]);
            load_settings();
            RobotsService::getInstance()->writeFile();
            LlmsService::getInstance()->writeFile();

            return update_json_success();
        } catch (Exception $e) {
            return json_fail($e->getMessage());
        }
    }
}
