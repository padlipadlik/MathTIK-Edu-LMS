<?php
/**
 * Definisi Route Web & API Internal MathTIK Edu LMS
 *
 * @var \App\Core\Router $router
 */

// Installer Wizard (dapat diakses sebelum database dikonfigurasi; dikunci oleh install/installed.lock)
$router->any('/install', 'InstallController@index');

// Autentikasi
$router->get('/login', 'AuthController@showLogin', ['installed', 'guest']);
$router->post('/login', 'AuthController@login', ['installed', 'guest', 'csrf']);
$router->post('/logout', 'AuthController@logout', ['installed', 'auth', 'csrf']);

// Halaman Publik / Landing atau Query Route ?page=ai&action=*
if (($_GET['page'] ?? '') === 'ai') {
    $router->get('/', 'AiController@index', ['installed', 'auth']);
    $router->post('/', static function (): void {
        $action = (string) ($_GET['action'] ?? '');
        $ai = new \App\Controllers\AiController();
        if ($action === 'ask') {
            $ai->ask();
            return;
        }
        if ($action === 'generate-quiz') {
            $ai->generateQuiz();
            return;
        }
        if ($action === 'save-questions') {
            $ai->saveQuestions();
            return;
        }
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Aksi AI tidak dikenali.']);
    }, ['installed', 'auth', 'csrf']);
} else {
    $router->get('/', 'HomeController@index', ['installed']);
}

// Modul EduBot AI (Clean MVC Routes)
$router->group(['prefix' => '/ai', 'middleware' => ['installed', 'auth']], function ($router) {
    $router->get('/', 'AiController@index');
    $router->post('/ask', 'AiController@ask', ['csrf']);
    $router->post('/generate-quiz', 'AiController@generateQuiz', ['role:admin,guru,wali_kelas', 'csrf']);
    $router->post('/save-questions', 'AiController@saveQuestions', ['role:admin,guru,wali_kelas', 'csrf']);
});

// Modul Ujian Online (CBT)
$router->group(['prefix' => '/quiz', 'middleware' => ['installed', 'auth']], function ($router) {
    $router->get('/{id:\d+}', 'QuizController@take');
    $router->post('/{id:\d+}/autosave', 'QuizController@autosave', ['csrf']);
    $router->post('/{id:\d+}/submit', 'QuizController@submit', ['csrf']);
    $router->get('/result/{attemptId:\d+}', 'QuizController@result');
});

// Modul Gamifikasi & Leaderboard
$router->get('/leaderboard', 'LeaderboardController@index', ['installed', 'auth']);
$router->get('/gamification', 'LeaderboardController@index', ['installed', 'auth']);

// Modul Forum Diskusi (Nested / Threaded Replies)
$router->group(['prefix' => '/forum', 'middleware' => ['installed', 'auth']], function ($router) {
    $router->get('/', 'ForumController@index');
    $router->post('/store', 'ForumController@store', ['csrf']);
    $router->get('/{id:\d+}', 'ForumController@viewThread');
    $router->post('/{id:\d+}/reply', 'ForumController@reply', ['csrf']);
    $router->post('/like', 'ForumController@like', ['csrf']);
});

// Contoh Grup Route Terproteksi RBAC:
// $router->group(['prefix' => '/admin', 'middleware' => ['installed', 'auth', 'role:admin']], function ($router) {
//     $router->get('/dashboard', 'Admin\\DashboardController@index');
// });
//
// $router->group(['prefix' => '/cbt', 'middleware' => ['installed', 'auth', 'role:siswa,guru']], function ($router) {
//     $router->get('/{quizId:\\d+}', 'CbtController@show');
// });
