<?php

namespace App\Http\Controllers;

use DateTime;
use App\Models\User;
use App\Models\UserRelation;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Throwable;

class UserController extends Controller
{
    private ?User $loggedUser;

    public function __construct()
    {
        /** @var ?User $user */
        $user = Auth::user();
        $this->loggedUser = $user;
    }

    public function update(Request $request)
    {
        $log = ['message' => ''];

        $email           = strtolower((string) $request->input('email'));
        $emailConfirm    = strtolower((string) $request->input('email_confirm'));
        $birthdate       = $request->input('birthdate');
        $password        = $request->input('password');
        $newPassword     = $request->input('new_password');
        $passwordConfirm = $request->input('password_confirm');
        
        $user = $this->loggedUser;

        if ($email || $emailConfirm) {
            if(!$password || !$email || !$emailConfirm) {
                $log['message'] = 'Fill all fields.';
                return $log;
            }
            if(!Hash::check($password, $user->password)) {
                $log['message'] = 'Incorrect password.';
                return $log;
            }
            if($email !== $emailConfirm) {
                $log['message'] = 'Emails do not match.';
                return $log;
            }
            if($email === $user->email) {
                $log['message'] = 'New email must be different from the current one.';
                return $log;
            }
        
            $validator = Validator::make(
                ['email' => $email],
                ['email' => ['email:rfc,dns', 'regex:/\.[a-z]{2,}$/i']]
            );

            if($validator->fails()) {
                $log['message'] = 'Invalid Email.';
                return $log;
            }

            $emailExist = User::where('email', $email)->count();

            if($emailExist > 0) {
                $log['message'] = 'Email already in use.';
                return $log;
            }

            $user->email = $email;
        }

        $limit = ['name' => 80, 'city' => 60, 'work' => 60];

        foreach ($limit as $field => $max) {
            if($request->filled($field)) {
                if(mb_strlen($request->input($field)) > $max) {
                    $log['message'] = "Field {$field} accepts max {$max} characters.";
                    return $log;
                }

                $user->$field = $request->input($field);
            }
        }

        if ($birthdate) {
            $date = date_create_from_format('!Y-m-d', $birthdate);

            if($date === false || $date->format('Y-m-d') !== $birthdate) {
                $log['message'] = 'Invalid birthdate.';
                return $log;
            }

            $today          = new DateTime('today');
            $minimumAllowed = new DateTime('1900-01-01');

            if($date > $today || $date < $minimumAllowed) {
                $log['message'] = 'Birthdate must be between 1900 and today.';
                return $log;
            }

            $user->birthdate = $birthdate;
        }

        if ($newPassword || $passwordConfirm) {
            if(!$password || !$newPassword || !$passwordConfirm) {
                $log['message'] = 'Fill all fields.';
                return $log;
            }
            if(!Hash::check($password, $user->password)) {
                $log['message'] = 'Current password incorrect.';
                return $log;
            }
            if($newPassword !== $passwordConfirm) {
                $log['message'] = 'Passwords do not match.';
                return $log;
            }
            if(preg_match('/[\p{So}\x{10000}-\x{10FFFF}]/u', $newPassword)) {
                $log['message'] = 'Password cannot contain emojis.';
                return $log;
            }
            if(mb_strlen($newPassword) < 8 || mb_strlen($newPassword) > 30) {
                $log['message'] = 'Password cannot be smaller than 8 or bigger than 30 characters.';
                return $log;
            }
            if(Hash::check($newPassword, $user->password)) {
                $log['message'] = 'New password cannot be the current one.';
                return $log;
            }

            $user->password = Hash::make($newPassword);
        }

        $user->save();

        return $log;
    }

    public function updateAvatar(Request $request)
    {
        $log = ['message' => ''];

        $allowedTypes = ['image/jpg', 'image/jpeg', 'image/png'];
        $image        = $request->file('avatar');
        $byteLimit    = 2 * 1024 * 1024;

        if(!$image) {
            $log['message'] = 'No file sent.';
            return $log;
        }
        if(!in_array($image->getClientMimeType(), $allowedTypes)) {
            $log['message'] = 'File type not supported.';
            return $log;
        }
        if($image->getSize() > $byteLimit) {
            $log['message'] = 'File max size is 2MB.';
            return $log;
        }

        $fileName = md5(time() . rand(0, 9999)) . '.jpg';

        $destinationPath = public_path('/media/avatar');

        try {
            $manager = ImageManager::usingDriver(Driver::class);
            $manager->decode($image->path())
                    ->cover(200, 200)
                    ->save($destinationPath . '/' . $fileName);
        } catch(Throwable $e) {
            Log::error('Fail to save/upload avatar.', [
                'error'   => $e->getMessage(),
                'id_user' => $this->loggedUser->id
            ]);

            return ['message' => 'Fail to save avatar image.'];
        }

        $user = $this->loggedUser;
        $user->avatar = $fileName;
        $user->save();

        $log['url'] = url('/media/avatar/' . $fileName);

        return $log;
    }

    public function updateCover(Request $request)
    {
        $log = ['message' => ''];

        $allowedTypes = ['image/jpg', 'image/jpeg', 'image/png'];

        $image = $request->file('cover');

        if ($image) {
            if (in_array($image->getClientMimeType(), $allowedTypes)) {
                $fileName = md5(time() . rand(0, 9999)) . '.jpg';

                $destinationPath = public_path('/media/cover');

                $manager = ImageManager::usingDriver(Driver::class);
                $img = $manager->decode($image->path())
                    ->cover(850, 310)
                    ->save($destinationPath . '/' . $fileName);

                $user = $this->loggedUser;
                $user->cover = $fileName;
                $user->save();

                $log['url'] = url('/media/cover/' . $fileName);

            } else {
                $log = ['message' => 'File type not supported'];
                return $log;
            }
        } else {
            $log = ['message' => 'No file sent'];
            return $log;
        }

        return $log;
    }

    public function read($id = false)
    {
       $log = ['message' => ''];

       if ($id) {
        $info = User::find($id);
        if(!$info) {
            $log['message'] = 'No user found.';

            return $log;
        } 
       } else {
        $info = $this->loggedUser;
       }

       $info['avatar'] = url('media/avatar/' . $info['avatar']);
       $info['cover']  = url('media/cover/' . $info['cover']);

       $info['me'] = ($info['id'] == $this->loggedUser['id']) 
                    ? true
                    : false;

        $dateFrom    = new DateTime($info['birthdate']);
        $dateTo      = new DateTime('today');
        $info['age'] = $dateFrom->diff($dateTo)->y;

       $log['data'] = $info;

       $info['followers'] = UserRelation::where('user_to', $info['id'])->count();
       $info['following'] = UserRelation::where('user_from', $info['id'])->count();

       $info['photos'] = Post::where('id_user', $info['id'])
                        ->where('type', 'photo')
                        ->count();

       $hasRelation = UserRelation::where('user_from', $this->loggedUser['id'])
                        ->where('user_to', $info['id'])
                        ->count();
       $info['isFollowing'] = ($hasRelation > 0)
                        ? true
                        : false;

       return $log;
    }

    public function follow(string $id)
    {
        $log = ['message' => ''];

        if ($id == $this->loggedUser->id) {
            $log['message'] = 'User cannot follow their self';
            return $log;
        }

        $userExist = User::find($id);
        if($userExist) {
            $relation = UserRelation::where('user_from', $this->loggedUser->id)
                                    ->where('user_to', $id)
                                    ->first();
            
            if($relation) {
                $relation->delete();
                info('follow');
            } else {
                $newRelation            = new UserRelation();
                $newRelation->user_from = $this->loggedUser->id;
                $newRelation->user_to   = $id;
                $newRelation->save();
            }
        } else {
            $log['message'] = 'User not found.';
            return $log;
        }

        return $log;
    }

    public function followers($id)
    {
        $log = ['message' => ''];

        $userExist = User::find($id);
        if ($userExist) {
            $followers = UserRelation::where('user_to', $id)->get();
            $following = UserRelation::where('user_from', $id)->get();

            $log['followers'] = [];
            $log['following'] = [];

            foreach($followers as $follower) {
                $user = User::find($follower['user_from']);
                $log['followers'][] = [
                    'id'     => $user['id'],
                    'name'   => $user['name'],
                    'avatar' => url('media/avatar/' . $user['avatar'])
                ];
            }

            foreach($following as $follower) {
                $user = User::find($follower['user_to']);
                $log['following'][] = [
                    'id'     => $user['id'],
                    'name'   => $user['name'],
                    'avatar' => url('media/avatar/' . $user['avatar'])
                ];
            }
        } else {
            $log['message'] = 'User not found.';
            return $log;
        }

        return $log;
    }
}
