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

// Halaman Publik / Landing
$router->get('/', 'HomeController@index', ['installed']);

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

// Contoh Grup Route Terproteksi RBAC:
// $router->group(['prefix' => '/admin', 'middleware' => ['installed', 'auth', 'role:admin']], function ($router) {
//     $router->get('/dashboard', 'Admin\\DashboardController@index');
// });
//
// $router->group(['prefix' => '/cbt', 'middleware' => ['installed', 'auth', 'role:siswa,guru']], function ($router) {
//     $router->get('/{quizId:\\d+}', 'CbtController@show');
// });
