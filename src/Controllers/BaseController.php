<?php
declare(strict_types=1);

namespace DonorNexa\Controllers;

use DonorNexa\Core\Auth;
use DonorNexa\Core\Csrf;
use DonorNexa\Core\Session;
use DonorNexa\Exceptions\ForbiddenException;
use DonorNexa\Exceptions\ValidationException;
use DonorNexa\Models\User;
use DonorNexa\Repositories\NotificationRepository;
use DonorNexa\Repositories\RequestRepository;
use DonorNexa\Services\ReportService;

abstract class BaseController
{
    public function __construct()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!Csrf::verify($token)) {
                throw new ForbiddenException('Your form expired or the security token was invalid. Please go back, refresh the page and try again.');
            }
        }
    }

    protected function user(): User
    {
        return Auth::user();
    }

    //display a view with optional data and title, also passes the current user and unread notification count to the view, and any flash messages and errors
    protected function render(string $view, array $data = [], string $title = ''): void
    {
        $authUser = Auth::user();
        $unread = $authUser ? (new NotificationRepository())->unreadCount($authUser->id) : 0;
        $messages = Session::messages();
        $errors = $data['errors'] ?? [];
        extract($data, EXTR_SKIP);

        ob_start();
        require BASE_PATH . '/templates/' . $view . '.php';
        $content = ob_get_clean();
        require BASE_PATH . '/templates/layout.php';
    }

    //redirects user to another page, optionally passing query parameters
    protected function go(string $route, array $params = []): void
    {
        redirect($route, $params);
    }
//temporary flash message storage for the next request, used for success or error messages
    protected function flash(string $type, string $message): void
    {
        Session::flash($type, $message);
    }

    //validates input data and handles validation errors by flashing old input and error messages, then redirecting to the specified route
    protected function failValidation(ValidationException $e, string $route, array $params = []): void
    {
        Session::flashOld($_POST);
        $_SESSION['_errors'] = $e->errors();
        $this->flash('error', $e->getMessage());
        $this->go($route, $params);
    }

    protected function pullErrors(): array
    {
        $errors = $_SESSION['_errors'] ?? [];//retrieve validation errors from session
        unset($_SESSION['_errors']);//clear them
        return $errors;//ensure one error each time in an array format, even if there is only one error
    }

    protected function input(string $key, string $default = ''): string//get user input from POST or GET, with a default value if not present, and trim whitespace
    {
        return trim((string) ($_POST[$key] ?? $_GET[$key] ?? $default));
    }

    protected function page(): int//curr page number for pagination, defaulting to 1 if not specified or invalid
    {
        return max(1, (int) ($_GET['page'] ?? 1));
    }

    protected function filters(array $keys): array
    {//filters from URL, and return them as an associative array with trimmed values, defaulting to empty strings if not present
        $f = [];
        foreach ($keys as $k) {
            $f[$k] = trim((string) ($_GET[$k] ?? ''));
        }
        return $f;
    }
}

//controller for guests that don't require authentication, such as the home page and emergencies list
class PublicController extends BaseController
{
    public function home(): void
    {
        $this->render('public/home', [
            'stats'       => (new ReportService())->publicStats(),
            'emergencies' => (new RequestRepository())->publicActive(6),
        ], 'Home');
    }

    public function emergencies(): void
    {
        $this->render('public/emergencies', ['emergencies' => (new RequestRepository())->publicActive(50)], 'Active emergencies');
    }
}

class NotificationController extends BaseController
{
    public function index(): void
    {
        $repo = new NotificationRepository();
        $id = $this->user()->id;//curr user id
        $items = $repo->recent($id, 50);//atleast top 50 latest notifications for the user
        $this->render('partials/notifications', ['items' => $items], 'Notifications');//after rendering, mark all notifications as read for the user
        $repo->markAllRead($id);
    }
}
