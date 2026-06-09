<?php

namespace Database\Seeders;

use App\Models\Repository;
use Illuminate\Database\Seeder;

class RepositorySeeder extends Seeder
{
    public function run(): void
    {
        $repositories = [
            [
                'name' => 'app-server',
                'git_url' => 'git@github.com:example/app-server.git',
                'default_branch' => 'main',
                'description' => 'バックエンド API サーバー（Laravel）。Swagger 定義に基づく REST API を提供する。',
            ],
            [
                'name' => 'frontend',
                'git_url' => 'git@github.com:example/frontend.git',
                'default_branch' => 'main',
                'description' => 'エンドユーザー向けフロントエンド（React/TypeScript）。app-server の API を消費する。',
            ],
            [
                'name' => 'admin-web',
                'git_url' => 'git@github.com:example/admin-web.git',
                'default_branch' => 'main',
                'description' => '社内管理画面（React/TypeScript）。CSV 出力やマスタ管理などの管理機能を持つ。',
            ],
        ];

        foreach ($repositories as $repository) {
            Repository::updateOrCreate(['name' => $repository['name']], $repository);
        }
    }
}
