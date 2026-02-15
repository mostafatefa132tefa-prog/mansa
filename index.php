<?php
session_start();
ob_start();

// الاتصال بقاعدة البيانات
$conn = new mysqli('localhost', 'root', '', 'school_system');
if ($conn->connect_error) {
    die("فشل الاتصال: " . $conn->connect_error);
}

// إعدادات الموقع
$site_name = "المنصة التعليمية المتكاملة";
$site_version = "4.0";
$upload_dir = 'uploads/';

// إنشاء المجلدات إذا مش موجودة
$folders = ['', 'videos/', 'profiles/', 'homeworks/', 'files/', 'books/', 'projects/', 'streams/'];
foreach ($folders as $folder) {
    if (!file_exists($upload_dir . $folder)) {
        mkdir($upload_dir . $folder, 0777, true);
    }
}

// =============== دوال مساعدة ===============

function addNotification($user_id, $type, $content, $link = '') {
    global $conn;
    $conn->query("INSERT INTO notifications (user_id, type, content, link) VALUES ('$user_id', '$type', '$content', '$link')");
}

function addPoints($user_id, $points, $action) {
    global $conn;
    $conn->query("INSERT INTO points_history (user_id, points, action) VALUES ('$user_id', '$points', '$action')");
    $conn->query("UPDATE users SET points = points + $points WHERE id = '$user_id'");
    
    // التحقق من الشارات
    $user_points = $conn->query("SELECT points FROM users WHERE id = '$user_id'")->fetch_assoc()['points'];
    $badges = $conn->query("SELECT * FROM badges WHERE points_required <= $user_points AND id NOT IN (SELECT badge_id FROM user_badges WHERE user_id = '$user_id')");
    while ($badge = $badges->fetch_assoc()) {
        $conn->query("INSERT INTO user_badges (user_id, badge_id) VALUES ('$user_id', '{$badge['id']}')");
        addNotification($user_id, 'badge', "🎉 حصلت على شارة: {$badge['name']}", "index.php#profile");
    }
}

function timeAgo($timestamp) {
    $time_ago = strtotime($timestamp);
    $current_time = time();
    $time_difference = $current_time - $time_ago;
    $seconds = $time_difference;
    
    $minutes = round($seconds / 60);
    $hours = round($seconds / 3600);
    $days = round($seconds / 86400);
    $weeks = round($seconds / 604800);
    $months = round($seconds / 2629440);
    $years = round($seconds / 31553280);
    
    if ($seconds <= 60) return "منذ لحظات";
    else if ($minutes <= 60) return "منذ $minutes دقيقة" . ($minutes > 1 ? "" : "");
    else if ($hours <= 24) return "منذ $hours ساعة" . ($hours > 1 ? "" : "");
    else if ($days <= 7) return "منذ $days يوم" . ($days > 1 ? "" : "");
    else if ($weeks <= 4.3) return "منذ $weeks أسبوع" . ($weeks > 1 ? "" : "");
    else if ($months <= 12) return "منذ $months شهر" . ($months > 1 ? "" : "");
    else return "منذ $years سنة" . ($years > 1 ? "" : "");
}

// =============== معالجة الإجراءات ===============

// تسجيل الخروج
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

// تبديل الوضع الليلي/النهاري
if (isset($_GET['toggle_theme'])) {
    $_SESSION['dark_mode'] = !($_SESSION['dark_mode'] ?? false);
    header("Location: index.php");
    exit();
}

// تسجيل الدخول
if (isset($_POST['login'])) {
    $email = $conn->real_escape_string($_POST['email']);
    $password = md5($_POST['password']);
    $res = $conn->query("SELECT * FROM users WHERE email='$email' AND password='$password'");
    if ($res->num_rows > 0) {
        $_SESSION['user'] = $res->fetch_assoc();
        addPoints($_SESSION['user']['id'], 10, 'تسجيل دخول يومي');
        header("Location: index.php");
    } else {
        $error = "❌ بريد إلكتروني أو كلمة مرور غير صحيحة";
    }
}

// إنشاء حساب
if (isset($_POST['register'])) {
    $fullname = $conn->real_escape_string($_POST['fullname']);
    $email = $conn->real_escape_string($_POST['email']);
    $password = md5($_POST['password']);
    $location = $conn->real_escape_string($_POST['location'] ?? '');
    
    $profile_image = 'default.png';
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
        $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $profile_image = time() . '_' . rand(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_dir . 'profiles/' . $profile_image);
    }
    
    $check = $conn->query("SELECT * FROM users WHERE email='$email'");
    if ($check->num_rows > 0) {
        $error = "❌ البريد الإلكتروني موجود بالفعل";
    } else {
        $conn->query("INSERT INTO users (fullname, email, password, location, profile_image, role, points) 
                      VALUES ('$fullname', '$email', '$password', '$location', '$profile_image', 'student', 50)");
        
        $user_id = $conn->insert_id;
        addPoints($user_id, 50, 'إنشاء حساب جديد');
        
        $res = $conn->query("SELECT * FROM users WHERE id='$user_id'");
        $_SESSION['user'] = $res->fetch_assoc();
        header("Location: index.php");
    }
}

// تحديث البروفايل
if (isset($_POST['update_profile'])) {
    $user_id = $_SESSION['user']['id'];
    $fullname = $conn->real_escape_string($_POST['fullname']);
    $location = $conn->real_escape_string($_POST['location']);
    
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
        $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $profile_image = time() . '_' . rand(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_dir . 'profiles/' . $profile_image);
        $conn->query("UPDATE users SET fullname='$fullname', location='$location', profile_image='$profile_image' WHERE id='$user_id'");
    } else {
        $conn->query("UPDATE users SET fullname='$fullname', location='$location' WHERE id='$user_id'");
    }
    
    $res = $conn->query("SELECT * FROM users WHERE id='$user_id'");
    $_SESSION['user'] = $res->fetch_assoc();
    
    addPoints($user_id, 5, 'تحديث البروفايل');
    $success = "✅ تم تحديث البروفايل";
}

// رفع كتاب للمكتبة
if (isset($_POST['upload_book']) && $_SESSION['user']['role'] == 'admin') {
    $title = $conn->real_escape_string($_POST['title']);
    $author = $conn->real_escape_string($_POST['author']);
    $description = $conn->real_escape_string($_POST['description']);
    $category = $conn->real_escape_string($_POST['category']);
    
    if (isset($_FILES['book_file']) && $_FILES['book_file']['error'] == 0) {
        $ext = pathinfo($_FILES['book_file']['name'], PATHINFO_EXTENSION);
        $file_name = time() . '_' . rand(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['book_file']['tmp_name'], $upload_dir . 'books/' . $file_name);
        
        $cover_image = 'default-book.jpg';
        if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] == 0) {
            $cover_ext = pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION);
            $cover_image = time() . '_cover_' . rand(1000, 9999) . '.' . $cover_ext;
            move_uploaded_file($_FILES['cover_image']['tmp_name'], $upload_dir . 'books/' . $cover_image);
        }
        
        $conn->query("INSERT INTO library_books (title, author, description, file_path, cover_image, category, uploaded_by) 
                      VALUES ('$title', '$author', '$description', '$file_name', '$cover_image', '$category', '{$_SESSION['user']['id']}')");
        
        $book_success = "✅ تم رفع الكتاب";
    }
}

// إضافة لمفضلة
if (isset($_GET['favorite'])) {
    $user_id = $_SESSION['user']['id'];
    $book_id = $_GET['favorite'];
    $conn->query("INSERT IGNORE INTO user_favorites (user_id, book_id) VALUES ('$user_id', '$book_id')");
    header("Location: index.php#library");
}

// إنشاء مشروع جماعي
if (isset($_POST['create_project']) && $_SESSION['user']['role'] == 'admin') {
    $title = $conn->real_escape_string($_POST['title']);
    $description = $conn->real_escape_string($_POST['description']);
    $deadline = $_POST['deadline'];
    $max_team_size = $_POST['max_team_size'];
    
    $conn->query("INSERT INTO projects (title, description, teacher_id, deadline, max_team_size) 
                  VALUES ('$title', '$description', '{$_SESSION['user']['id']}', '$deadline', '$max_team_size')");
    
    $project_success = "✅ تم إنشاء المشروع";
}

// إنشاء فريق لمشروع
if (isset($_POST['create_team'])) {
    $project_id = $_POST['project_id'];
    $team_name = $conn->real_escape_string($_POST['team_name']);
    
    $conn->query("INSERT INTO project_teams (project_id, name) VALUES ('$project_id', '$team_name')");
    $team_id = $conn->insert_id;
    
    // إضافة الطالب كقائد للفريق
    $conn->query("INSERT INTO team_members (team_id, student_id, role) VALUES ('$team_id', '{$_SESSION['user']['id']}', 'leader')");
    
    $team_success = "✅ تم إنشاء الفريق";
}

// الانضمام لفريق
if (isset($_GET['join_team'])) {
    $team_id = $_GET['join_team'];
    $student_id = $_SESSION['user']['id'];
    
    // التحقق من العدد
    $members_count = $conn->query("SELECT COUNT(*) as count FROM team_members WHERE team_id='$team_id'")->fetch_assoc()['count'];
    $max_size = $conn->query("SELECT p.max_team_size FROM projects p JOIN project_teams pt ON p.id = pt.project_id WHERE pt.id='$team_id'")->fetch_assoc()['max_team_size'];
    
    if ($members_count < $max_size) {
        $conn->query("INSERT INTO team_members (team_id, student_id) VALUES ('$team_id', '$student_id')");
        $join_success = "✅ انضممت للفريق بنجاح";
    } else {
        $join_error = "❌ الفريق مكتمل";
    }
    
    header("Location: index.php#projects");
}

// رفع ملف مشروع
if (isset($_POST['upload_project_file'])) {
    $team_id = $_POST['team_id'];
    $user_id = $_SESSION['user']['id'];
    
    if (isset($_FILES['project_file']) && $_FILES['project_file']['error'] == 0) {
        $ext = pathinfo($_FILES['project_file']['name'], PATHINFO_EXTENSION);
        $file_name = time() . '_' . rand(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['project_file']['tmp_name'], $upload_dir . 'projects/' . $file_name);
        
        $conn->query("INSERT INTO project_files (team_id, file_name, file_path, uploaded_by) 
                      VALUES ('$team_id', '{$_FILES['project_file']['name']}', '$file_name', '$user_id')");
        
        $file_success = "✅ تم رفع الملف";
    }
}

// إضافة موضوع في المنتدى
if (isset($_POST['create_topic'])) {
    $title = $conn->real_escape_string($_POST['title']);
    $content = $conn->real_escape_string($_POST['content']);
    $user_id = $_SESSION['user']['id'];
    
    $conn->query("INSERT INTO forum_topics (title, content, user_id) VALUES ('$title', '$content', '$user_id')");
    
    addPoints($user_id, 15, 'موضوع جديد في المنتدى');
    $topic_success = "✅ تم إنشاء الموضوع";
}

// إضافة رد في المنتدى
if (isset($_POST['add_reply'])) {
    $topic_id = $_POST['topic_id'];
    $content = $conn->real_escape_string($_POST['content']);
    $user_id = $_SESSION['user']['id'];
    
    $conn->query("INSERT INTO forum_replies (topic_id, user_id, content) VALUES ('$topic_id', '$user_id', '$content')");
    
    addPoints($user_id, 5, 'مشاركة في المنتدى');
    header("Location: index.php?topic=$topic_id#forum");
}

// التصويت على رد
if (isset($_POST['vote_reply'])) {
    $reply_id = $_POST['reply_id'];
    $user_id = $_SESSION['user']['id'];
    $vote_type = $_POST['vote_type'];
    
    $conn->query("INSERT INTO forum_votes (user_id, reply_id, vote_type) VALUES ('$user_id', '$reply_id', '$vote_type')");
    
    if ($vote_type == 'up') {
        $conn->query("UPDATE forum_replies SET votes_count = votes_count + 1 WHERE id='$reply_id'");
        
        // صاحب الرد يحصل على نقاط
        $reply_owner = $conn->query("SELECT user_id FROM forum_replies WHERE id='$reply_id'")->fetch_assoc()['user_id'];
        addPoints($reply_owner, 2, 'تصويت إيجابي على ردك');
    }
}

// إضافة مذكرة خاصة
if (isset($_POST['add_note'])) {
    $user_id = $_SESSION['user']['id'];
    $title = $conn->real_escape_string($_POST['title']);
    $content = $conn->real_escape_string($_POST['content']);
    $color = $_POST['color'] ?? '#fff9c4';
    $reminder = $_POST['reminder'] ?? null;
    $is_important = isset($_POST['is_important']) ? 1 : 0;
    
    $conn->query("INSERT INTO user_notes (user_id, title, content, color, reminder_date, is_important) 
                  VALUES ('$user_id', '$title', '$content', '$color', " . ($reminder ? "'$reminder'" : "NULL") . ", '$is_important')");
    
    $note_success = "✅ تم إضافة المذكرة";
}

// تحديث مذكرة
if (isset($_POST['update_note'])) {
    $note_id = $_POST['note_id'];
    $title = $conn->real_escape_string($_POST['title']);
    $content = $conn->real_escape_string($_POST['content']);
    $color = $_POST['color'];
    $reminder = $_POST['reminder'] ?? null;
    $is_important = isset($_POST['is_important']) ? 1 : 0;
    
    $conn->query("UPDATE user_notes SET title='$title', content='$content', color='$color', reminder_date=" . ($reminder ? "'$reminder'" : "NULL") . ", is_important='$is_important' WHERE id='$note_id'");
    
    $note_success = "✅ تم تحديث المذكرة";
}

// حذف مذكرة
if (isset($_GET['delete_note'])) {
    $note_id = $_GET['delete_note'];
    $conn->query("DELETE FROM user_notes WHERE id='$note_id' AND user_id='{$_SESSION['user']['id']}'");
    header("Location: index.php#notes");
}

// تسجيل حضور
if (isset($_GET['check_in'])) {
    $student_id = $_SESSION['user']['id'];
    $lesson_id = $_GET['check_in'];
    $today = date('Y-m-d');
    
    $check = $conn->query("SELECT * FROM attendance WHERE student_id='$student_id' AND date='$today'");
    if ($check->num_rows == 0) {
        $conn->query("INSERT INTO attendance (student_id, lesson_id, date, status, check_in_time) 
                      VALUES ('$student_id', '$lesson_id', '$today', 'present', NOW())");
        
        addPoints($student_id, 10, 'حضور مبكر');
        $attendance_success = "✅ تم تسجيل حضورك";
    }
}

// إرسال رسالة (شات)
if (isset($_POST['send_message'])) {
    $sender_id = $_SESSION['user']['id'];
    $receiver_id = $_POST['receiver_id'];
    $message = $conn->real_escape_string($_POST['message']);
    
    $conn->query("INSERT INTO messages (sender_id, receiver_id, message) VALUES ('$sender_id', '$receiver_id', '$message')");
    
    addNotification($receiver_id, 'message', "رسالة جديدة من {$_SESSION['user']['fullname']}", "index.php?chat=$sender_id");
    
    $check = $conn->query("SELECT * FROM conversations WHERE (user1_id='$sender_id' AND user2_id='$receiver_id') OR (user1_id='$receiver_id' AND user2_id='$sender_id')");
    if ($check->num_rows > 0) {
        $conn->query("UPDATE conversations SET last_message='$message', last_message_time=NOW() WHERE (user1_id='$sender_id' AND user2_id='$receiver_id') OR (user1_id='$receiver_id' AND user2_id='$sender_id')");
    } else {
        $conn->query("INSERT INTO conversations (user1_id, user2_id, last_message) VALUES ('$sender_id', '$receiver_id', '$message')");
    }
    
    header("Location: index.php?chat=" . $receiver_id);
}

// جلب الرسائل
if (isset($_GET['get_messages'])) {
    $user_id = $_SESSION['user']['id'];
    $other_id = $_GET['other_id'];
    
    $conn->query("UPDATE messages SET is_read=1 WHERE sender_id='$other_id' AND receiver_id='$user_id'");
    
    $result = $conn->query("SELECT m.*, u.fullname, u.profile_image 
                            FROM messages m 
                            JOIN users u ON m.sender_id = u.id 
                            WHERE (m.sender_id='$user_id' AND m.receiver_id='$other_id') 
                               OR (m.sender_id='$other_id' AND m.receiver_id='$user_id') 
                            ORDER BY m.created_at ASC");
    
    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($messages);
    exit();
}

// جلب الإشعارات
if (isset($_GET['get_notifications'])) {
    $user_id = $_SESSION['user']['id'];
    $result = $conn->query("SELECT * FROM notifications WHERE user_id='$user_id' ORDER BY created_at DESC LIMIT 15");
    $notifications = [];
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
    
    $conn->query("UPDATE notifications SET is_read=1 WHERE user_id='$user_id'");
    
    header('Content-Type: application/json');
    echo json_encode($notifications);
    exit();
}

// رفع فيديو (للمدرس)
if (isset($_POST['upload_video']) && $_SESSION['user']['role'] == 'admin') {
    $title = $conn->real_escape_string($_POST['title']);
    $description = $conn->real_escape_string($_POST['description']);
    
    if (isset($_FILES['video_file']) && $_FILES['video_file']['error'] == 0) {
        $ext = pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION);
        $video_name = time() . '_' . rand(1000, 9999) . '.' . $ext;
        move_uploaded_file($_FILES['video_file']['tmp_name'], $upload_dir . 'videos/' . $video_name);
        
        $conn->query("INSERT INTO videos (title, description, video_file, uploaded_by) 
                      VALUES ('$title', '$description', '$video_name', '{$_SESSION['user']['id']}')");
        
        $students = $conn->query("SELECT id FROM users WHERE role='student'");
        while ($student = $students->fetch_assoc()) {
            addNotification($student['id'], 'video', "🎬 فيديو جديد: $title", "index.php#videos");
        }
        
        addPoints($_SESSION['user']['id'], 20, 'رفع فيديو');
        $video_success = "✅ تم رفع الفيديو";
    }
}

// إضافة درس
if (isset($_POST['add_lesson']) && $_SESSION['user']['role'] == 'admin') {
    $title = $conn->real_escape_string($_POST['title']);
    $content = $conn->real_escape_string($_POST['content']);
    $conn->query("INSERT INTO lessons (title, content) VALUES ('$title', '$content')");
    
    $students = $conn->query("SELECT id FROM users WHERE role='student'");
    while ($student = $students->fetch_assoc()) {
        addNotification($student['id'], 'lesson', "📚 درس جديد: $title", "index.php#lessons");
    }
    
    addPoints($_SESSION['user']['id'], 15, 'إضافة درس');
    $lesson_success = "✅ تم إضافة الدرس";
}

// إضافة واجب
if (isset($_POST['add_hw']) && $_SESSION['user']['role'] == 'admin') {
    $title = $conn->real_escape_string($_POST['title']);
    $desc = $conn->real_escape_string($_POST['description']);
    $conn->query("INSERT INTO homework (title, description) VALUES ('$title', '$desc')");
    
    $students = $conn->query("SELECT id FROM users WHERE role='student'");
    while ($student = $students->fetch_assoc()) {
        addNotification($student['id'], 'homework', "📝 واجب جديد: $title", "index.php#homework");
    }
    
    addPoints($_SESSION['user']['id'], 15, 'إضافة واجب');
    $hw_success = "✅ تم إضافة الواجب";
}

// تسليم واجب
if (isset($_POST['submit_homework'])) {
    $homework_id = $_POST['homework_id'];
    $student_id = $_SESSION['user']['id'];
    
    if (isset($_FILES['homework_file']) && $_FILES['homework_file']['error'] == 0) {
        $ext = pathinfo($_FILES['homework_file']['name'], PATHINFO_EXTENSION);
        $file_name = time() . '_' . $student_id . '.' . $ext;
        move_uploaded_file($_FILES['homework_file']['tmp_name'], $upload_dir . 'homeworks/' . $file_name);
        
        $conn->query("INSERT INTO homework_submissions (homework_id, student_id, file_name, file_path) 
                      VALUES ('$homework_id', '$student_id', '{$_FILES['homework_file']['name']}', '$file_name')");
        
        $teachers = $conn->query("SELECT id FROM users WHERE role='admin'");
        while ($teacher = $teachers->fetch_assoc()) {
            addNotification($teacher['id'], 'homework', "📥 تسليم واجب من {$_SESSION['user']['fullname']}", "index.php?grade_hw=$homework_id");
        }
        
        addPoints($student_id, 25, 'تسليم واجب');
        $submit_success = "✅ تم تسليم الواجب";
    }
}

// تصحيح واجب (للمدرس)
if (isset($_POST['grade_homework']) && $_SESSION['user']['role'] == 'admin') {
    $submission_id = $_POST['submission_id'];
    $grade = $_POST['grade'];
    $feedback = $conn->real_escape_string($_POST['feedback']);
    
    $conn->query("UPDATE homework_submissions SET grade='$grade', feedback='$feedback' WHERE id='$submission_id'");
    
    $sub = $conn->query("SELECT student_id FROM homework_submissions WHERE id='$submission_id'")->fetch_assoc();
    addNotification($sub['student_id'], 'grade', "📊 تم تصحيح واجبك: الدرجة $grade", "index.php#homework");
    addPoints($sub['student_id'], $grade, 'درجة واجب');
    
    $grade_success = "✅ تم تصحيح الواجب";
}

// إضافة تعليق
if (isset($_POST['add_comment'])) {
    $user_id = $_SESSION['user']['id'];
    $lesson_id = $_POST['lesson_id'] ?: null;
    $video_id = $_POST['video_id'] ?: null;
    $comment = $conn->real_escape_string($_POST['comment']);
    
    $conn->query("INSERT INTO comments (lesson_id, video_id, user_id, comment) VALUES ('$lesson_id', '$video_id', '$user_id', '$comment')");
    
    if ($_SESSION['user']['role'] == 'student') {
        $teachers = $conn->query("SELECT id FROM users WHERE role='admin'");
        while ($teacher = $teachers->fetch_assoc()) {
            addNotification($teacher['id'], 'comment', "💬 تعليق جديد من {$_SESSION['user']['fullname']}", "index.php#comments");
        }
    }
    
    addPoints($user_id, 3, 'تعليق');
    header("Location: index.php" . ($lesson_id ? "#lesson_$lesson_id" : "#video_$video_id"));
}

// تحديث نقاط الطالب (تصويت)
if (isset($_POST['vote_comment'])) {
    $comment_id = $_POST['comment_id'];
    $comment_owner = $conn->query("SELECT user_id FROM comments WHERE id='$comment_id'")->fetch_assoc()['user_id'];
    addPoints($comment_owner, 1, 'تصويت على تعليقك');
}

$current_user = $_SESSION['user'] ?? null;
$isAdmin = ($current_user && $current_user['role'] == 'admin');
$dark_mode = $_SESSION['dark_mode'] ?? false;
$unread_notifications = $current_user ? $conn->query("SELECT COUNT(*) as count FROM notifications WHERE user_id='{$current_user['id']}' AND is_read=0")->fetch_assoc()['count'] : 0;
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo $dark_mode ? '#0f172a' : '#0e7490'; ?>">
    <title><?php echo $site_name; ?></title>
    
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            -webkit-tap-highlight-color: transparent;
        }

        html, body {
            overflow-x: hidden;
        }

        :root {
            --primary: #0e7490;
            --primary-dark: #0d6b7a;
            --primary-light: #06b6d4;
            --accent: #f59e0b;
            --secondary: #10b981;
            --danger: #dc2626;
            --warning: #f59e0b;
            --info: #0284c7;
            
            --bg-primary: <?php echo $dark_mode ? '#0f172a' : '#f0fdfa'; ?>;
            --bg-secondary: <?php echo $dark_mode ? '#1e293b' : '#ffffff'; ?>;
            --text-primary: <?php echo $dark_mode ? '#f1f5f9' : '#0f172a'; ?>;
            --text-secondary: <?php echo $dark_mode ? '#94a3b8' : '#475569'; ?>;
            --border-color: <?php echo $dark_mode ? '#334155' : '#e2e8f0'; ?>;
            --text-muted: <?php echo $dark_mode ? '#64748b' : '#64748b'; ?>;
            
            --shadow-sm: 0 1px 2px rgba(14, 116, 144, 0.05);
            --shadow-md: 0 4px 16px rgba(14, 116, 144, 0.1);
            --shadow-lg: 0 12px 32px rgba(14, 116, 144, 0.12);
            --shadow-xl: 0 24px 48px rgba(14, 116, 144, 0.15);
            
            --glass-bg: <?php echo $dark_mode ? 'rgba(30, 41, 59, 0.9)' : 'rgba(255, 255, 255, 0.9)'; ?>;
            --glass-border: <?php echo $dark_mode ? 'rgba(148, 163, 184, 0.1)' : 'rgba(14, 116, 144, 0.1)'; ?>;
            
            --radius-sm: 0.5rem;
            --radius-md: 0.625rem;
            --radius-lg: 0.875rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.25rem;
            --radius-full: 9999px;
            --transition: 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'Tajawal', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            transition: background 0.3s ease, color 0.3s ease;
            min-height: 100vh;
            line-height: 1.65;
            font-size: 16px;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }

        ::selection {
            background: rgba(14, 116, 144, 0.25);
            color: inherit;
        }

        /* Glassmorphism */
        .glass {
            background: var(--glass-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border);
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-xl);
        }

        /* Neomorphism */
        .neo {
            background: var(--bg-secondary);
            box-shadow: <?php echo $dark_mode ? 
                '4px 4px 12px #020617, -4px -4px 12px #1e293b' : 
                '4px 4px 12px #cbd5e1, -4px -4px 12px #ffffff'; ?>;
            border-radius: var(--radius-2xl);
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        @keyframes slideIn {
            from { transform: translateX(-100%); }
            to { transform: translateX(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .pulse {
            animation: pulse 2s infinite;
        }

        /* Layout */
        .app-container {
            display: flex;
            min-height: 100vh;
            min-height: 100dvh;
        }

        .main-content {
            width: 100%;
            min-width: 0;
        }

        .auth-wrapper {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            padding-bottom: max(2rem, env(safe-area-inset-bottom));
            background: linear-gradient(135deg, #0e7490 0%, #06b6d4 50%, #14b8a6 100%);
            position: relative;
            overflow: hidden;
        }
        .auth-wrapper::before {
            content: '';
            position: absolute;
            width: 400px;
            height: 400px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            top: -100px;
            right: -100px;
        }
        .auth-wrapper::after {
            content: '';
            position: absolute;
            width: 300px;
            height: 300px;
            background: rgba(255,255,255,0.08);
            border-radius: 50%;
            bottom: -50px;
            left: -50px;
        }

        .auth-card {
            width: 100%;
            max-width: 440px;
            padding: 2.5rem;
            padding-left: max(2.5rem, env(safe-area-inset-left));
            padding-right: max(2.5rem, env(safe-area-inset-right));
            position: relative;
            z-index: 1;
        }

        /* Sidebar */
        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.35);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            z-index: 40;
            opacity: 0;
            transition: opacity var(--transition);
        }

        .sidebar-overlay.active {
            opacity: 1;
        }

        .sidebar {
            width: 280px;
            max-width: 85vw;
            background: linear-gradient(180deg, var(--primary-dark) 0%, var(--primary) 100%);
            border-left: none;
            padding: 1.5rem;
            padding-top: max(1.5rem, env(safe-area-inset-top));
            padding-left: max(1.5rem, env(safe-area-inset-left));
            position: fixed;
            top: 0;
            right: 0;
            height: 100vh;
            height: 100dvh;
            overflow-y: auto;
            overflow-x: hidden;
            transition: transform var(--transition), box-shadow var(--transition);
            z-index: 50;
            box-shadow: -8px 0 32px rgba(14, 116, 144, 0.2);
        }

        .main-content {
            flex: 1;
            min-width: 0;
            margin-right: 280px;
            padding: 1.5rem;
            padding-right: max(1.5rem, env(safe-area-inset-right));
            padding-bottom: max(1.5rem, env(safe-area-inset-bottom));
        }

        /* Profile Card - داخل السايدبار الداكن */
        .profile-card {
            text-align: center;
            padding: 1.25rem;
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(8px);
            border-radius: var(--radius-xl);
            color: white;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .profile-image {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            border: 3px solid rgba(255, 255, 255, 0.4);
            margin-bottom: 0.75rem;
            object-fit: cover;
        }

        .profile-name {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: white;
        }

        .profile-role {
            display: inline-block;
            padding: 0.2rem 0.75rem;
            background: rgba(255, 255, 255, 0.25);
            border-radius: var(--radius-full);
            font-size: 0.75rem;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .profile-points {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.95);
        }

        /* Navigation */
        .nav-menu {
            list-style: none;
            margin-top: 1.5rem;
        }

        .nav-item {
            margin-bottom: 0.5rem;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 1rem;
            border-radius: var(--radius-md);
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            transition: all var(--transition);
            position: relative;
        }

        .nav-link:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        .nav-link:hover i {
            color: var(--accent);
        }

        .nav-link i {
            width: 20px;
            color: rgba(255, 255, 255, 0.8);
        }

        .nav-link[style*="color: var(--danger)"] {
            color: #fca5a5 !important;
        }
        .nav-link[style*="color: var(--danger)"]:hover {
            background: rgba(220, 38, 38, 0.3);
            color: #fecaca !important;
        }

        .badge {
            background: var(--accent);
            color: #0f172a;
            border-radius: var(--radius-full);
            padding: 0.15rem 0.5rem;
            font-size: 0.7rem;
            font-weight: 700;
            margin-right: auto;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: transform var(--transition), box-shadow var(--transition);
            border: 1px solid var(--border-color);
            border-right: 4px solid var(--primary);
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-right-color: var(--primary-light);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }

        .stat-info h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .stat-info p {
            color: var(--text-secondary);
            font-size: 0.875rem;
        }

        /* Content Sections */
        .section {
            background: var(--bg-secondary);
            border-radius: var(--radius-2xl);
            padding: 1.75rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--border-color);
        }

        .section-title i {
            color: var(--primary);
            font-size: 1.1rem;
        }

        /* Cards Grid */
        .grid-3 {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
        }

        /* Content Card */
        .content-card {
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 1.25rem;
            border: 1px solid var(--border-color);
            transition: transform var(--transition), border-color var(--transition), box-shadow var(--transition);
        }

        .content-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
            box-shadow: var(--shadow-md);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .card-title {
            font-weight: 600;
            font-size: 1rem;
        }

        .card-badge {
            padding: 0.25rem 0.75rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-radius: var(--radius-full);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .card-content {
            color: var(--text-secondary);
            font-size: 0.9375rem;
            line-height: 1.65;
            margin-bottom: 1rem;
        }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color);
            font-size: 0.75rem;
            color: var(--text-secondary);
        }

        /* Forms */
        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            font-size: 0.875rem;
        }

        .form-control {
            width: 100%;
            padding: 0.875rem 1rem;
            min-height: 48px;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            color: var(--text-primary);
            font-size: 1rem;
            font-family: inherit;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(14, 116, 144, 0.2);
        }

        .form-control::placeholder {
            color: var(--text-muted);
        }

        /* Buttons */
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 0.75rem;
            font-weight: 600;
            font-size: 0.875rem;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px -4px rgba(14, 116, 144, 0.4);
        }

        .btn-secondary {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 2px solid var(--border-color);
        }
        .btn-secondary:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-block {
            width: 100%;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            position: sticky;
            top: 0;
            z-index: 40;
            padding: 1rem 0;
            background: linear-gradient(90deg, var(--bg-primary) 0%, transparent 100%);
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .topbar-title {
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--primary);
        }

        .topbar-menu-btn {
            width: 44px;
            height: 44px;
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            display: none;
            align-items: center;
            justify-content: center;
            background: var(--bg-secondary);
            color: var(--primary);
            cursor: pointer;
            transition: all var(--transition);
        }
        .topbar-menu-btn:hover {
            background: var(--primary);
            color: white;
        }

        /* Notifications */
        .notification-bar {
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
        }

        .notification-icon {
            position: relative;
            cursor: pointer;
            padding: 0.5rem 0.75rem;
            border-radius: var(--radius-md);
            transition: background var(--transition);
        }
        .notification-icon:hover {
            background: rgba(14, 116, 144, 0.1);
        }

        .notification-icon i {
            font-size: 1.35rem;
            color: var(--primary);
        }

        .notification-count {
            position: absolute;
            top: -2px;
            right: 2px;
            background: var(--accent);
            color: #0f172a;
            border-radius: var(--radius-full);
            padding: 0.15rem 0.4rem;
            font-size: 0.65rem;
            font-weight: 700;
        }

        .notification-dropdown {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            margin-top: 0.5rem;
            width: min(320px, calc(100vw - 2rem));
            max-height: 400px;
            overflow-y: auto;
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-xl);
            z-index: 100;
        }

        .notification-item {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            cursor: pointer;
            transition: background 0.3s;
        }

        .notification-item:hover {
            background: var(--bg-primary);
        }

        .notification-item.unread {
            background: rgba(14, 116, 144, 0.08);
        }

        /* Chat */
        .chat-container {
            background: var(--bg-secondary);
            border-radius: 1rem;
            overflow: hidden;
            height: 500px;
            display: flex;
            border: 1px solid var(--border-color);
        }

        .chat-sidebar {
            width: 280px;
            background: var(--bg-primary);
            border-left: 1px solid var(--border-color);
            overflow-y: auto;
        }

        .chat-user {
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            cursor: pointer;
            border-bottom: 1px solid var(--border-color);
            transition: background 0.3s;
        }

        .chat-user:hover {
            background: var(--bg-secondary);
        }

        .chat-user.active {
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .chat-user-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        .chat-main {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .chat-messages {
            flex: 1;
            padding: 1.5rem;
            overflow-y: auto;
            background: var(--bg-primary);
        }

        .message {
            margin-bottom: 1rem;
            display: flex;
        }

        .message.sent {
            justify-content: flex-end;
        }

        .message-content {
            max-width: 70%;
            padding: 0.75rem 1rem;
            border-radius: 1rem;
            position: relative;
        }

        .message.sent .message-content {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }

        .message.received .message-content {
            background: var(--bg-secondary);
            color: var(--text-primary);
        }

        .message-time {
            font-size: 0.625rem;
            margin-top: 0.25rem;
            opacity: 0.7;
        }

        .chat-input {
            padding: 1rem;
            background: var(--bg-secondary);
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 0.5rem;
        }

        .chat-input input {
            flex: 1;
            padding: 0.75rem 1rem;
            background: var(--bg-primary);
            border: 1px solid var(--border-color);
            border-radius: 2rem;
            color: var(--text-primary);
        }

        .chat-input button {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            border: none;
            cursor: pointer;
            transition: transform 0.3s;
        }

        .chat-input button:hover {
            transform: scale(1.1);
        }

        /* Library */
        .book-card {
            display: flex;
            gap: 1rem;
            background: var(--bg-secondary);
            border-radius: var(--radius-xl);
            padding: 1rem;
            border: 1px solid var(--border-color);
            transition: all var(--transition);
        }
        .book-card:hover {
            border-color: var(--primary);
        }

        .book-cover {
            width: 80px;
            height: 100px;
            object-fit: cover;
            border-radius: var(--radius-md);
        }

        .book-info {
            flex: 1;
        }

        .book-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .book-author {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }

        /* Notes */
        .notes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1rem;
        }

        .note-card {
            padding: 1rem;
            border-radius: 1rem;
            min-height: 150px;
            display: flex;
            flex-direction: column;
        }

        .note-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .note-content {
            flex: 1;
            font-size: 0.875rem;
            opacity: 0.8;
        }

        /* Forum */
        .forum-topic {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            cursor: pointer;
            transition: background 0.3s;
        }

        .forum-topic:hover {
            background: var(--bg-primary);
        }

        .topic-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .topic-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.75rem;
            color: var(--text-secondary);
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            justify-content: center;
            align-items: center;
            z-index: 1000;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .modal-content {
            background: var(--bg-secondary);
            border-radius: var(--radius-2xl);
            padding: 2rem;
            width: 500px;
            max-width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: var(--shadow-xl);
            border: 1px solid var(--border-color);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-close {
            font-size: 1.5rem;
            cursor: pointer;
            opacity: 0.5;
            transition: opacity 0.3s;
        }

        .modal-close:hover {
            opacity: 1;
        }

        /* Theme Toggle */
        .theme-toggle {
            position: fixed;
            bottom: 24px;
            left: 24px;
            width: 52px;
            height: 52px;
            border-radius: var(--radius-xl);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 20px rgba(14, 116, 144, 0.4);
            z-index: 100;
            transition: transform var(--transition), box-shadow var(--transition);
        }

        .theme-toggle:hover {
            transform: scale(1.08);
            box-shadow: 0 8px 28px rgba(14, 116, 144, 0.5);
        }

        /* Responsive - شاشات كبيرة جداً */
        @media (min-width: 1600px) {
            .main-content {
                max-width: 1400px;
                margin-left: auto;
            }
        }

        /* شاشات متوسطة كبيرة */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .grid-3 {
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            }
            .grid-2 {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
        }

        /* تابلت */
        @media (max-width: 1024px) {
            .sidebar {
                width: 260px;
            }
            .main-content {
                margin-right: 260px;
                padding: 1.25rem;
            }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .grid-3, .grid-2 {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
                gap: 1.25rem;
            }
            .section-title {
                font-size: 1.15rem;
            }
            .notification-dropdown {
                width: 280px;
            }
        }

        /* موبايل أفقي / تابلت عمودي */
        @media (max-width: 768px) {
            .sidebar-overlay {
                display: block;
                pointer-events: none;
            }
            .sidebar-overlay.active {
                pointer-events: auto;
            }
            .sidebar {
                width: 280px;
                transform: translateX(100%);
                box-shadow: -12px 0 48px rgba(14, 116, 144, 0.25);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-right: 0;
                padding: 1rem;
                padding-left: max(1rem, env(safe-area-inset-left));
            }
            .section {
                padding: 1.25rem;
            }
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            .stat-card {
                padding: 1.25rem;
            }
            .grid-3, .grid-2 {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            .notification-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
                padding: 1rem;
            }
            .topbar-menu-btn {
                display: flex;
                min-width: 44px;
                min-height: 44px;
            }
            .chat-container {
                flex-direction: column;
                height: 70vh;
            }
            .chat-sidebar {
                width: 100%;
                max-height: 200px;
                border-left: none;
                border-bottom: 1px solid var(--border-color);
            }
            .modal-content {
                width: 95%;
                max-height: 90vh;
                padding: 1.5rem;
            }
            .stat-icon {
                width: 48px;
                height: 48px;
                font-size: 1.25rem;
            }
            .stat-info h3 {
                font-size: 1.35rem;
            }
            .message-content {
                max-width: 85%;
            }
        }

        /* موبايل */
        @media (max-width: 576px) {
            .auth-wrapper {
                padding: 1rem;
            }
            .auth-wrapper::before,
            .auth-wrapper::after {
                width: 200px;
                height: 200px;
            }
            .auth-card {
                padding: 1.5rem;
            }
            .stats-grid {
                gap: 0.75rem;
            }
            .stat-card {
                padding: 1rem;
                flex-direction: row;
            }
            .section {
                padding: 1.125rem;
            }
            .section-title {
                font-size: 1rem;
                padding-bottom: 0.75rem;
            }
            .content-card {
                padding: 1rem;
            }
            .card-header {
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            .card-footer {
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            .btn {
                padding: 0.65rem 1rem;
                font-size: 0.875rem;
                min-height: 44px;
            }
            .form-control {
                min-height: 44px;
                padding: 0.75rem 1rem;
            }
        }

        /* موبايل صغير */
        @media (max-width: 480px) {
            body {
                font-size: 15px;
            }
            .main-content {
                padding: 0.75rem;
            }
            .section {
                padding: 1rem;
                border-radius: var(--radius-lg);
            }
            .profile-card {
                padding: 1.25rem;
            }
            .profile-image {
                width: 80px;
                height: 80px;
            }
            .auth-card {
                padding: 1.5rem;
            }
            .btn {
                padding: 0.875rem 1.25rem;
                min-height: 48px;
            }
            .theme-toggle {
                width: 48px;
                height: 48px;
                bottom: max(1rem, env(safe-area-inset-bottom));
                left: max(1rem, env(safe-area-inset-left));
            }
            .section-title {
                font-size: 1.1rem;
            }
            .notes-grid {
                grid-template-columns: 1fr;
            }
            .book-card {
                flex-direction: column;
            }
            .book-cover {
                width: 100%;
                height: 160px;
                min-height: 160px;
            }
            .book-info .btn {
                padding: 0.35rem 0.6rem;
                font-size: 0.8rem;
            }
            .notification-dropdown {
                width: calc(100vw - 2rem);
                left: 50%;
                transform: translateX(-50%);
            }
        }

        /* جداول متجاوبة */
        @media (max-width: 768px) {
            table {
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            table th, table td {
                white-space: nowrap;
            }
        }

        /* فيديوهات متجاوبة */
        .content-card video {
            max-width: 100%;
            height: auto;
        }

        .activity-chart {
            display: flex;
            gap: 0.5rem;
            height: 150px;
            align-items: flex-end;
        }
        @media (max-width: 480px) {
            .activity-chart {
                height: 120px;
                gap: 0.25rem;
            }
        }

        /* تحسينات للمس */
        @media (hover: none) and (pointer: coarse) {
            .nav-link, .btn, .chat-user, .forum-topic {
                min-height: 44px;
            }
            .notification-icon {
                min-height: 44px;
                min-width: 44px;
            }
        }

        /* تحسين القراءة */
        @media (max-width: 768px) {
            .card-content, .book-info p {
                font-size: 0.875rem;
            }
        }

        /* صور متجاوبة */
        img, video {
            max-width: 100%;
            height: auto;
        }

        /* منع تكسر النصوص */
        .card-title, .book-title, .topic-title {
            word-break: break-word;
        }

        /* موبايل أفقي */
        @media (max-height: 500px) and (orientation: landscape) {
            .auth-wrapper {
                padding: 1rem;
                align-items: flex-start;
            }
            .auth-card {
                padding: 1rem;
            }
            .sidebar {
                overflow-y: auto;
            }
            .profile-card {
                padding: 1rem;
            }
            .profile-image {
                width: 50px;
                height: 50px;
            }
        }

        /* Loading */
        .skeleton {
            background: linear-gradient(90deg, var(--bg-primary) 25%, var(--bg-secondary) 50%, var(--bg-primary) 75%);
            background-size: 200% 100%;
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 0.75rem;
            margin-bottom: 1rem;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid var(--secondary);
            color: #059669;
        }

        .alert-danger {
            background: rgba(220, 38, 38, 0.1);
            border: 1px solid var(--danger);
            color: var(--danger);
        }

        /* Animations */
        .hover-scale {
            transition: transform 0.3s;
        }

        .hover-scale:hover {
            transform: scale(1.05);
        }
    </style>
</head>
<body>
    <!-- Theme Toggle -->
    <a href="?toggle_theme" class="theme-toggle">
        <i class="fas <?php echo $dark_mode ? 'fa-sun' : 'fa-moon'; ?>"></i>
    </a>

<?php if (!$current_user): ?>

    <!-- ========== صفحة تسجيل الدخول ========== -->
    <div class="auth-wrapper">
        <div class="glass auth-card">
            <div style="text-align: center; margin-bottom: 2rem;">
                <div style="width: 80px; height: 80px; margin: 0 auto 1rem; background: rgba(255,255,255,0.2); border-radius: 1.5rem; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-graduation-cap" style="font-size: 2.5rem; color: white;"></i>
                </div>
                <h1 style="margin-top: 0; font-size: 1.5rem; font-weight: 800; color: white;"><?php echo $site_name; ?></h1>
                <p style="color: rgba(255,255,255,0.8); font-size: 0.9rem; margin-top: 0.5rem;">مرحباً بك في منصتك التعليمية</p>
            </div>
            
            <div style="display: flex; gap: 0.5rem; margin-bottom: 2rem; background: rgba(255,255,255,0.1); padding: 0.25rem; border-radius: var(--radius-lg);">
                <button id="btn-login" class="btn btn-primary" style="flex: 1; border-radius: 0.5rem;" onclick="showLogin()">تسجيل دخول</button>
                <button id="btn-register" class="btn" style="flex: 1; background: transparent; border: none; color: rgba(255,255,255,0.8); border-radius: 0.5rem;" onclick="showRegister()">حساب جديد</button>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- نموذج تسجيل الدخول -->
            <div id="login-form" style="display: block;">
                <form method="post">
                    <div class="form-group">
                        <label class="form-label">البريد الإلكتروني</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">كلمة المرور</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" name="login" class="btn btn-primary btn-block">
                        <i class="fas fa-sign-in-alt"></i> دخول
                    </button>
                </form>
            </div>
            
            <!-- نموذج إنشاء حساب -->
            <div id="register-form" style="display: none;">
                <form method="post" enctype="multipart/form-data">
                    <div class="form-group">
                        <label class="form-label">الاسم الكامل</label>
                        <input type="text" name="fullname" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">البريد الإلكتروني</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">كلمة المرور</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">المكان</label>
                        <input type="text" name="location" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">الصورة الشخصية</label>
                        <input type="file" name="profile_image" class="form-control" accept="image/*">
                    </div>
                    <button type="submit" name="register" class="btn btn-primary btn-block">
                        <i class="fas fa-user-plus"></i> إنشاء حساب
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function showLogin() {
            document.getElementById('login-form').style.display = 'block';
            document.getElementById('register-form').style.display = 'none';
            document.getElementById('btn-login').className = 'btn btn-primary';
            document.getElementById('btn-register').className = 'btn';
            document.getElementById('btn-register').style.background = 'transparent';
            document.getElementById('btn-register').style.color = 'rgba(255,255,255,0.8)';
        }
        function showRegister() {
            document.getElementById('login-form').style.display = 'none';
            document.getElementById('register-form').style.display = 'block';
            document.getElementById('btn-register').className = 'btn btn-primary';
            document.getElementById('btn-login').className = 'btn';
            document.getElementById('btn-login').style.background = 'transparent';
            document.getElementById('btn-login').style.color = 'rgba(255,255,255,0.8)';
        }
    </script>

<?php else: ?>

    <!-- ========== التطبيق الرئيسي ========== -->
    <div class="app-container">
        <!-- طبقة التعتيم عند فتح القائمة على الموبايل -->
        <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
        <!-- الشريط الجانبي -->
        <div class="sidebar">
            <div class="profile-card">
                <img src="uploads/profiles/<?php echo $current_user['profile_image']; ?>" class="profile-image" onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($current_user['fullname']); ?>&background=0e7490&color=fff'">
                <h2 class="profile-name"><?php echo $current_user['fullname']; ?></h2>
                <span class="profile-role">
                    <?php echo $isAdmin ? 'مدرس' : 'طالب'; ?>
                </span>
                <div class="profile-points">
                    <i class="fas fa-star"></i>
                    <span><?php echo number_format($current_user['points'] ?? 0); ?> نقطة</span>
                </div>
            </div>
            
            <!-- الشارات -->
            <?php
            $user_badges = $conn->query("SELECT b.* FROM user_badges ub JOIN badges b ON ub.badge_id = b.id WHERE ub.user_id = '{$current_user['id']}' LIMIT 3");
            if ($user_badges->num_rows > 0):
            ?>
            <div style="margin-bottom: 1.5rem;">
                <div style="display: flex; gap: 0.5rem; justify-content: center;">
                    <?php while ($badge = $user_badges->fetch_assoc()): ?>
                        <div class="glass" style="padding: 0.5rem; text-align: center;" title="<?php echo $badge['description']; ?>">
                            <i class="fas <?php echo $badge['icon']; ?>" style="color: gold;"></i>
                            <div style="font-size: 0.625rem;"><?php echo $badge['name']; ?></div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- قائمة التنقل -->
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="#dashboard" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i>
                        لوحة التحكم
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#lessons" class="nav-link">
                        <i class="fas fa-book"></i>
                        الدروس
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#homework" class="nav-link">
                        <i class="fas fa-tasks"></i>
                        الواجبات
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#videos" class="nav-link">
                        <i class="fas fa-video"></i>
                        الفيديوهات
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#library" class="nav-link">
                        <i class="fas fa-book-open"></i>
                        المكتبة
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#projects" class="nav-link">
                        <i class="fas fa-project-diagram"></i>
                        المشاريع
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#forum" class="nav-link">
                        <i class="fas fa-comments"></i>
                        المنتدى
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#notes" class="nav-link">
                        <i class="fas fa-sticky-note"></i>
                        المذكرات
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#chat" class="nav-link">
                        <i class="fas fa-comment-dots"></i>
                        المحادثات
                        <?php
                        $unread_chats = $conn->query("SELECT COUNT(*) as count FROM messages WHERE receiver_id='{$current_user['id']}' AND is_read=0")->fetch_assoc()['count'];
                        if ($unread_chats > 0):
                        ?>
                            <span class="badge"><?php echo $unread_chats; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <?php if ($isAdmin): ?>
                <li class="nav-item">
                    <a href="#add-content" class="nav-link">
                        <i class="fas fa-plus-circle"></i>
                        إضافة محتوى
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a href="#calendar" class="nav-link">
                        <i class="fas fa-calendar-alt"></i>
                        التقويم
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#attendance" class="nav-link">
                        <i class="fas fa-calendar-check"></i>
                        الحضور
                    </a>
                </li>
                <li class="nav-item">
                    <a href="?logout" class="nav-link" style="color: var(--danger);">
                        <i class="fas fa-sign-out-alt"></i>
                        تسجيل خروج
                    </a>
                </li>
            </ul>
        </div>
        
        <!-- المحتوى الرئيسي -->
        <div class="main-content">
            
            <div class="topbar">
                <div class="topbar-left">
                    <button class="topbar-menu-btn" onclick="toggleSidebar()">
                        <i class="fas fa-bars"></i>
                    </button>
                    <span class="topbar-title"><?php echo $site_name; ?></span>
                </div>
                <div style="font-size: 0.875rem; color: var(--text-secondary);">
                    الإصدار <?php echo $site_version; ?>
                </div>
            </div>
            
            <!-- شريط الإشعارات -->
            <div class="notification-bar">
                <div>
                    <i class="fas fa-calendar-day" style="color: var(--primary);"></i>
                    <?php echo date('l, d F Y'); ?>
                </div>
                <div class="notification-icon" onclick="toggleNotifications()">
                    <i class="fas fa-bell"></i>
                    <?php if ($unread_notifications > 0): ?>
                        <span class="notification-count"><?php echo $unread_notifications; ?></span>
                    <?php endif; ?>
                    
                    <div class="notification-dropdown" id="notificationDropdown">
                        <div style="padding: 1rem; background: var(--bg-primary); font-weight: 600;">
                            الإشعارات
                        </div>
                        <div id="notificationsList">
                            <div style="padding: 1rem; text-align: center;">جاري التحميل...</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- لوحة التحكم الإحصائية -->
            <div id="dashboard" class="section fade-in">
                <h2 class="section-title">
                    <i class="fas fa-tachometer-alt"></i>
                    لوحة التحكم
                </h2>
                
                <?php
                $stats = [
                    'students' => $conn->query("SELECT COUNT(*) as count FROM users WHERE role='student'")->fetch_assoc()['count'],
                    'lessons' => $conn->query("SELECT COUNT(*) as count FROM lessons")->fetch_assoc()['count'],
                    'homework' => $conn->query("SELECT COUNT(*) as count FROM homework")->fetch_assoc()['count'],
                    'videos' => $conn->query("SELECT COUNT(*) as count FROM videos")->fetch_assoc()['count'],
                ];
                ?>
                
                <div class="stats-grid">
                    <div class="stat-card hover-scale">
                        <div class="stat-icon"><i class="fas fa-users"></i></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['students']; ?></h3>
                            <p>إجمالي الطلاب</p>
                        </div>
                    </div>
                    <div class="stat-card hover-scale">
                        <div class="stat-icon"><i class="fas fa-book"></i></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['lessons']; ?></h3>
                            <p>الدروس</p>
                        </div>
                    </div>
                    <div class="stat-card hover-scale">
                        <div class="stat-icon"><i class="fas fa-tasks"></i></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['homework']; ?></h3>
                            <p>الواجبات</p>
                        </div>
                    </div>
                    <div class="stat-card hover-scale">
                        <div class="stat-icon"><i class="fas fa-video"></i></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['videos']; ?></h3>
                            <p>الفيديوهات</p>
                        </div>
                    </div>
                </div>
                
                <!-- نقاط آخر 7 أيام (Chart بسيط) -->
                <div style="margin-top: 2rem;">
                    <h3 style="margin-bottom: 1rem; font-size: 1rem;">نشاط آخر 7 أيام</h3>
                    <div class="activity-chart">
                        <?php
                        for ($i = 6; $i >= 0; $i--) {
                            $date = date('Y-m-d', strtotime("-$i days"));
                            $count = $conn->query("SELECT COUNT(*) as count FROM points_history WHERE DATE(created_at) = '$date'")->fetch_assoc()['count'];
                            $height = max(20, $count * 10);
                            echo "<div style='flex:1; text-align: center;'>";
                            echo "<div style='background: var(--primary); height: {$height}px; border-radius: 0.5rem 0.5rem 0 0;'></div>";
                            echo "<div style='font-size:0.75rem; margin-top:0.25rem;'>" . date('d/m', strtotime($date)) . "</div>";
                            echo "</div>";
                        }
                        ?>
                    </div>
                </div>
            </div>
            
            <!-- الدروس -->
            <div id="lessons" class="section">
                <h2 class="section-title">
                    <i class="fas fa-book"></i>
                    أحدث الدروس
                </h2>
                
                <div class="grid-2">
                    <?php
                    $lessons = $conn->query("SELECT * FROM lessons ORDER BY created_at DESC LIMIT 6");
                    while ($lesson = $lessons->fetch_assoc()):
                    ?>
                        <div class="content-card" id="lesson_<?php echo $lesson['id']; ?>">
                            <div class="card-header">
                                <span class="card-title"><?php echo $lesson['title']; ?></span>
                                <span class="card-badge"><i class="fas fa-book-open"></i> درس</span>
                            </div>
                            <div class="card-content">
                                <?php echo nl2br(substr($lesson['content'], 0, 150)) . '...'; ?>
                            </div>
                            <div class="card-footer">
                                <span><i class="fas fa-clock"></i> <?php echo timeAgo($lesson['created_at']); ?></span>
                                <button class="btn btn-secondary" onclick="openLesson(<?php echo $lesson['id']; ?>)">
                                    <i class="fas fa-eye"></i> قراءة
                                </button>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- الواجبات -->
            <div id="homework" class="section">
                <h2 class="section-title">
                    <i class="fas fa-tasks"></i>
                    الواجبات الحالية
                </h2>
                
                <div class="grid-2">
                    <?php
                    $homeworks = $conn->query("SELECT * FROM homework ORDER BY created_at DESC");
                    while ($hw = $homeworks->fetch_assoc()):
                    ?>
                        <div class="content-card">
                            <div class="card-header">
                                <span class="card-title"><?php echo $hw['title']; ?></span>
                                <span class="card-badge"><i class="fas fa-pencil-alt"></i> واجب</span>
                            </div>
                            <div class="card-content">
                                <?php echo nl2br(substr($hw['description'], 0, 150)) . '...'; ?>
                            </div>
                            <div class="card-footer">
                                <span><i class="fas fa-clock"></i> <?php echo timeAgo($hw['created_at']); ?></span>
                                <?php if (!$isAdmin): ?>
                                    <?php
                                    $submitted = $conn->query("SELECT * FROM homework_submissions WHERE homework_id={$hw['id']} AND student_id={$current_user['id']}");
                                    if ($submitted->num_rows > 0):
                                        $sub = $submitted->fetch_assoc();
                                    ?>
                                        <span style="color: var(--secondary);">
                                            <i class="fas fa-check-circle"></i> تم التسليم
                                            <?php if ($sub['grade']): ?>
                                                (<?php echo $sub['grade']; ?>/10)
                                            <?php endif; ?>
                                        </span>
                                    <?php else: ?>
                                        <button class="btn btn-primary" onclick="openHomeworkModal(<?php echo $hw['id']; ?>)">
                                            <i class="fas fa-upload"></i> تسليم
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- الفيديوهات -->
            <div id="videos" class="section">
                <h2 class="section-title">
                    <i class="fas fa-video"></i>
                    أحدث الفيديوهات
                </h2>
                
                <div class="grid-3">
                    <?php
                    $videos = $conn->query("SELECT v.*, u.fullname as teacher FROM videos v LEFT JOIN users u ON v.uploaded_by = u.id ORDER BY v.created_at DESC LIMIT 6");
                    while ($video = $videos->fetch_assoc()):
                    ?>
                        <div class="content-card">
                            <div style="position: relative;">
                                <video style="width: 100%; border-radius: 0.5rem; aspect-ratio: 16/9; background: #000;" controls>
                                    <source src="uploads/videos/<?php echo $video['video_file']; ?>">
                                </video>
                            </div>
                            <h4 style="margin: 0.5rem 0;"><?php echo $video['title']; ?></h4>
                            <p style="color: var(--text-secondary); font-size: 0.75rem;"><?php echo $video['teacher']; ?></p>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- المكتبة الرقمية -->
            <div id="library" class="section">
                <h2 class="section-title">
                    <i class="fas fa-book-open"></i>
                    المكتبة الرقمية
                </h2>
                
                <?php if ($isAdmin): ?>
                    <button class="btn btn-primary" onclick="openModal('book')" style="margin-bottom: 1rem;">
                        <i class="fas fa-plus"></i> إضافة كتاب
                    </button>
                <?php endif; ?>
                
                <div class="grid-2">
                    <?php
                    $books = $conn->query("SELECT b.*, u.fullname as uploader FROM library_books b LEFT JOIN users u ON b.uploaded_by = u.id ORDER BY b.created_at DESC LIMIT 6");
                    while ($book = $books->fetch_assoc()):
                        $is_favorite = $conn->query("SELECT * FROM user_favorites WHERE user_id='{$current_user['id']}' AND book_id='{$book['id']}'")->num_rows > 0;
                    ?>
                        <div class="book-card">
                            <img src="uploads/books/<?php echo $book['cover_image']; ?>" class="book-cover" onerror="this.src='https://via.placeholder.com/80x100?text=Book'">
                            <div class="book-info">
                                <h4 class="book-title"><?php echo $book['title']; ?></h4>
                                <div class="book-author"><?php echo $book['author']; ?></div>
                                <p style="font-size: 0.75rem; margin-bottom: 0.5rem;"><?php echo substr($book['description'], 0, 100); ?>...</p>
                                <div style="display: flex; gap: 0.5rem;">
                                    <a href="uploads/books/<?php echo $book['file_path']; ?>" class="btn btn-primary" style="padding: 0.25rem 0.75rem;" download>
                                        <i class="fas fa-download"></i> تحميل
                                    </a>
                                    <a href="?favorite=<?php echo $book['id']; ?>" class="btn btn-secondary" style="padding: 0.25rem 0.75rem;">
                                        <i class="fas <?php echo $is_favorite ? 'fa-star' : 'fa-star-o'; ?>"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- المشاريع الجماعية -->
            <div id="projects" class="section">
                <h2 class="section-title">
                    <i class="fas fa-project-diagram"></i>
                    المشاريع الجماعية
                </h2>
                
                <?php if ($isAdmin): ?>
                    <button class="btn btn-primary" onclick="openModal('project')" style="margin-bottom: 1rem;">
                        <i class="fas fa-plus"></i> مشروع جديد
                    </button>
                <?php endif; ?>
                
                <div class="grid-2">
                    <?php
                    $projects = $conn->query("SELECT p.*, u.fullname as teacher FROM projects p LEFT JOIN users u ON p.teacher_id = u.id ORDER BY p.created_at DESC");
                    while ($project = $projects->fetch_assoc()):
                    ?>
                        <div class="content-card">
                            <div class="card-header">
                                <span class="card-title"><?php echo $project['title']; ?></span>
                                <span class="card-badge"><i class="fas fa-users"></i> <?php echo $project['max_team_size']; ?></span>
                            </div>
                            <p class="card-content"><?php echo substr($project['description'], 0, 150); ?>...</p>
                            <div class="card-footer">
                                <span><i class="fas fa-calendar"></i> <?php echo $project['deadline']; ?></span>
                                <button class="btn btn-secondary" onclick="viewProject(<?php echo $project['id']; ?>)">
                                    <i class="fas fa-eye"></i> عرض
                                </button>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- المنتدى -->
            <div id="forum" class="section">
                <h2 class="section-title">
                    <i class="fas fa-comments"></i>
                    المنتدى التعليمي
                </h2>
                
                <button class="btn btn-primary" onclick="openModal('topic')" style="margin-bottom: 1rem;">
                    <i class="fas fa-plus"></i> موضوع جديد
                </button>
                
                <?php
                $topics = $conn->query("SELECT t.*, u.fullname, u.profile_image, 
                                         (SELECT COUNT(*) FROM forum_replies WHERE topic_id=t.id) as replies_count 
                                         FROM forum_topics t 
                                         JOIN users u ON t.user_id = u.id 
                                         ORDER BY t.is_pinned DESC, t.created_at DESC LIMIT 10");
                while ($topic = $topics->fetch_assoc()):
                ?>
                    <div class="forum-topic" onclick="viewTopic(<?php echo $topic['id']; ?>)">
                        <div style="display: flex; gap: 1rem;">
                            <img src="uploads/profiles/<?php echo $topic['profile_image']; ?>" style="width: 40px; height: 40px; border-radius: 50%;">
                            <div style="flex: 1;">
                                <div class="topic-title">
                                    <?php echo $topic['title']; ?>
                                    <?php if ($topic['is_pinned']): ?>
                                        <i class="fas fa-thumbtack" style="color: var(--warning);"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="topic-meta">
                                    <span><i class="fas fa-user"></i> <?php echo $topic['fullname']; ?></span>
                                    <span><i class="fas fa-clock"></i> <?php echo timeAgo($topic['created_at']); ?></span>
                                    <span><i class="fas fa-comment"></i> <?php echo $topic['replies_count']; ?> ردود</span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
            
            <!-- المذكرات -->
            <div id="notes" class="section">
                <h2 class="section-title">
                    <i class="fas fa-sticky-note"></i>
                    مذكراتي الخاصة
                </h2>
                
                <button class="btn btn-primary" onclick="openModal('note')" style="margin-bottom: 1rem;">
                    <i class="fas fa-plus"></i> مذكرة جديدة
                </button>
                
                <div class="notes-grid">
                    <?php
                    $notes = $conn->query("SELECT * FROM user_notes WHERE user_id='{$current_user['id']}' ORDER BY is_important DESC, created_at DESC");
                    while ($note = $notes->fetch_assoc()):
                    ?>
                        <div class="note-card" style="background: <?php echo $note['color']; ?>; color: #333;">
                            <div style="display: flex; justify-content: space-between;">
                                <h4 class="note-title">
                                    <?php echo $note['title']; ?>
                                    <?php if ($note['is_important']): ?>
                                        <i class="fas fa-exclamation-circle" style="color: var(--danger);"></i>
                                    <?php endif; ?>
                                </h4>
                                <div>
                                    <i class="fas fa-edit" onclick="editNote(<?php echo $note['id']; ?>)" style="cursor: pointer; margin-left: 0.5rem;"></i>
                                    <i class="fas fa-trash" onclick="deleteNote(<?php echo $note['id']; ?>)" style="cursor: pointer;"></i>
                                </div>
                            </div>
                            <p class="note-content"><?php echo nl2br(substr($note['content'], 0, 100)); ?>...</p>
                            <?php if ($note['reminder_date']): ?>
                                <div style="font-size: 0.75rem; margin-top: 0.5rem;">
                                    <i class="fas fa-bell"></i> <?php echo date('d/m/Y H:i', strtotime($note['reminder_date'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <!-- المحادثات -->
            <div id="chat" class="section">
                <h2 class="section-title">
                    <i class="fas fa-comment-dots"></i>
                    المحادثات
                </h2>
                
                <div class="chat-container">
                    <div class="chat-sidebar">
                        <?php if ($isAdmin): ?>
                            <?php
                            $users = $conn->query("SELECT u.*, 
                                                   (SELECT COUNT(*) FROM messages WHERE sender_id=u.id AND receiver_id='{$current_user['id']}' AND is_read=0) as unread,
                                                   (SELECT last_message FROM conversations WHERE (user1_id=u.id AND user2_id='{$current_user['id']}') OR (user1_id='{$current_user['id']}' AND user2_id=u.id) LIMIT 1) as last_msg
                                                   FROM users u WHERE role='student' ORDER BY unread DESC");
                            while ($chat_user = $users->fetch_assoc()):
                                $active = (isset($_GET['chat']) && $_GET['chat'] == $chat_user['id']) ? 'active' : '';
                            ?>
                                <div class="chat-user <?php echo $active; ?>" onclick="location.href='?chat=<?php echo $chat_user['id']; ?>#chat'">
                                    <img src="uploads/profiles/<?php echo $chat_user['profile_image']; ?>" class="chat-user-img">
                                    <div style="flex: 1;">
                                        <div style="display: flex; justify-content: space-between;">
                                            <span><?php echo $chat_user['fullname']; ?></span>
                                            <?php if ($chat_user['unread'] > 0): ?>
                                                <span class="badge"><?php echo $chat_user['unread']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="font-size: 0.75rem; opacity: 0.7;">
                                            <?php echo $chat_user['last_msg'] ? substr($chat_user['last_msg'], 0, 20) . '...' : 'ابدأ المحادثة'; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <?php
                            $teacher = $conn->query("SELECT * FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
                            $unread = $conn->query("SELECT COUNT(*) as count FROM messages WHERE sender_id='{$teacher['id']}' AND receiver_id='{$current_user['id']}' AND is_read=0")->fetch_assoc()['count'];
                            $active = (isset($_GET['chat']) && $_GET['chat'] == $teacher['id']) ? 'active' : '';
                            ?>
                            <div class="chat-user <?php echo $active; ?>" onclick="location.href='?chat=<?php echo $teacher['id']; ?>#chat'">
                                <img src="uploads/profiles/<?php echo $teacher['profile_image']; ?>" class="chat-user-img">
                                <div style="flex: 1;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <span><?php echo $teacher['fullname']; ?> (المدرس)</span>
                                        <?php if ($unread > 0): ?>
                                            <span class="badge"><?php echo $unread; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="chat-main">
                        <?php if (isset($_GET['chat'])): 
                            $chat_with = $_GET['chat'];
                            $other = $conn->query("SELECT * FROM users WHERE id='$chat_with'")->fetch_assoc();
                        ?>
                            <div class="chat-header" style="padding: 1rem; border-bottom: 1px solid var(--border-color);">
                                <div style="display: flex; align-items: center; gap: 0.5rem;">
                                    <img src="uploads/profiles/<?php echo $other['profile_image']; ?>" style="width: 30px; height: 30px; border-radius: 50%;">
                                    <span><?php echo $other['fullname']; ?></span>
                                </div>
                            </div>
                            
                            <div class="chat-messages" id="chatMessages"></div>
                            
                            <div class="chat-input">
                                <input type="text" id="messageInput" placeholder="اكتب رسالتك..." onkeypress="if(event.keyCode==13) sendMessage()">
                                <button onclick="sendMessage()"><i class="fas fa-paper-plane"></i></button>
                            </div>
                            
                            <script>
                            const otherId = <?php echo $chat_with; ?>;
                            
                            function loadMessages() {
                                fetch('index.php?get_messages=1&other_id=' + otherId)
                                    .then(response => response.json())
                                    .then(messages => {
                                        const chatDiv = document.getElementById('chatMessages');
                                        chatDiv.innerHTML = '';
                                        messages.forEach(msg => {
                                            const div = document.createElement('div');
                                            div.className = 'message ' + (msg.sender_id == <?php echo $current_user['id']; ?> ? 'sent' : 'received');
                                            div.innerHTML = `
                                                <div class="message-content">
                                                    ${msg.message}
                                                    <div class="message-time">${msg.created_at}</div>
                                                </div>
                                            `;
                                            chatDiv.appendChild(div);
                                        });
                                        chatDiv.scrollTop = chatDiv.scrollHeight;
                                    });
                            }
                            
                            function sendMessage() {
                                const input = document.getElementById('messageInput');
                                const msg = input.value.trim();
                                if (msg === '') return;
                                
                                const formData = new FormData();
                                formData.append('send_message', '1');
                                formData.append('receiver_id', otherId);
                                formData.append('message', msg);
                                
                                fetch('index.php', {
                                    method: 'POST',
                                    body: formData
                                }).then(() => {
                                    input.value = '';
                                    loadMessages();
                                });
                            }
                            
                            setInterval(loadMessages, 2000);
                            loadMessages();
                            </script>
                        <?php else: ?>
                            <div style="display: flex; justify-content: center; align-items: center; height: 100%;">
                                <i class="fas fa-comment-dots" style="font-size: 3rem; opacity: 0.3;"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <?php if ($isAdmin): ?>
            <!-- إضافة محتوى (للمدرس) -->
            <div id="add-content" class="section">
                <h2 class="section-title">
                    <i class="fas fa-plus-circle"></i>
                    إضافة محتوى جديد
                </h2>
                
                <div class="grid-2">
                    <!-- إضافة درس -->
                    <div class="content-card">
                        <h3 style="margin-bottom: 1rem;">إضافة درس</h3>
                        <?php if (isset($lesson_success)): ?>
                            <div class="alert alert-success"><?php echo $lesson_success; ?></div>
                        <?php endif; ?>
                        <form method="post">
                            <div class="form-group">
                                <input type="text" name="title" class="form-control" placeholder="عنوان الدرس" required>
                            </div>
                            <div class="form-group">
                                <textarea name="content" class="form-control" placeholder="محتوى الدرس" rows="4" required></textarea>
                            </div>
                            <button type="submit" name="add_lesson" class="btn btn-primary btn-block">
                                <i class="fas fa-save"></i> إضافة
                            </button>
                        </form>
                    </div>
                    
                    <!-- إضافة واجب -->
                    <div class="content-card">
                        <h3 style="margin-bottom: 1rem;">إضافة واجب</h3>
                        <?php if (isset($hw_success)): ?>
                            <div class="alert alert-success"><?php echo $hw_success; ?></div>
                        <?php endif; ?>
                        <form method="post">
                            <div class="form-group">
                                <input type="text" name="title" class="form-control" placeholder="عنوان الواجب" required>
                            </div>
                            <div class="form-group">
                                <textarea name="description" class="form-control" placeholder="وصف الواجب" rows="4" required></textarea>
                            </div>
                            <button type="submit" name="add_hw" class="btn btn-primary btn-block">
                                <i class="fas fa-save"></i> إضافة
                            </button>
                        </form>
                    </div>
                    
                    <!-- رفع فيديو -->
                    <div class="content-card">
                        <h3 style="margin-bottom: 1rem;">رفع فيديو</h3>
                        <?php if (isset($video_success)): ?>
                            <div class="alert alert-success"><?php echo $video_success; ?></div>
                        <?php endif; ?>
                        <form method="post" enctype="multipart/form-data">
                            <div class="form-group">
                                <input type="text" name="title" class="form-control" placeholder="عنوان الفيديو" required>
                            </div>
                            <div class="form-group">
                                <textarea name="description" class="form-control" placeholder="وصف الفيديو" rows="3"></textarea>
                            </div>
                            <div class="form-group">
                                <input type="file" name="video_file" class="form-control" accept="video/*" required>
                            </div>
                            <button type="submit" name="upload_video" class="btn btn-primary btn-block">
                                <i class="fas fa-upload"></i> رفع
                            </button>
                        </form>
                    </div>
                    
                    
                </div>
            </div>
            <?php endif; ?>
            
            <!-- التقويم -->
            <div id="calendar" class="section">
                <h2 class="section-title">
                    <i class="fas fa-calendar-alt"></i>
                    التقويم الدراسي
                </h2>
                
                <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 0.5rem; margin-bottom: 1rem;">
                    <?php
                    $days = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
                    foreach ($days as $day):
                    ?>
                        <div style="text-align: center; font-weight: 600; padding: 0.5rem;"><?php echo $day; ?></div>
                    <?php endforeach; ?>
                    
                    <?php
                    $first_day = date('N', strtotime(date('Y-m-01'))) - 1;
                    $days_in_month = date('t');
                    
                    for ($i = 0; $i < $first_day; $i++) {
                        echo '<div></div>';
                    }
                    
                    for ($day = 1; $day <= $days_in_month; $day++) {
                        $date = date('Y-m') . '-' . str_pad($day, 2, '0', STR_PAD_LEFT);
                        $events = $conn->query("SELECT COUNT(*) as count FROM calendar_events WHERE event_date='$date'")->fetch_assoc()['count'];
                        $is_today = ($date == date('Y-m-d'));
                        ?>
                        <div style="background: <?php echo $is_today ? 'var(--primary)' : 'var(--bg-primary)'; ?>; 
                                    border-radius: 0.5rem; padding: 0.5rem; text-align: center; 
                                    position: relative; min-height: 60px;">
                            <div style="font-weight: 600;"><?php echo $day; ?></div>
                            <?php if ($events > 0): ?>
                                <span style="background: var(--secondary); color: white; 
                                           border-radius: 9999px; padding: 0.125rem 0.375rem; 
                                           font-size: 0.625rem;"><?php echo $events; ?></span>
                            <?php endif; ?>
                        </div>
                        <?php
                    }
                    ?>
                </div>
                
                <!-- أحداث اليوم -->
                <?php
                $today_events = $conn->query("SELECT e.*, u.fullname as creator FROM calendar_events e LEFT JOIN users u ON e.created_by = u.id WHERE e.event_date = CURDATE() ORDER BY e.event_time");
                if ($today_events->num_rows > 0):
                ?>
                    <div style="margin-top: 1rem;">
                        <h4 style="margin-bottom: 0.5rem;">أحداث اليوم</h4>
                        <?php while ($event = $today_events->fetch_assoc()): ?>
                            <div class="alert" style="border-right: 4px solid var(--primary);">
                                <div style="display: flex; justify-content: space-between;">
                                    <span><?php echo $event['title']; ?></span>
                                    <span><?php echo $event['event_time']; ?></span>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- الحضور -->
            <div id="attendance" class="section">
                <h2 class="section-title">
                    <i class="fas fa-calendar-check"></i>
                    سجل الحضور
                </h2>
                
                <?php if (!$isAdmin): ?>
                    <!-- تسجيل حضور للطلاب -->
                    <?php
                    $today_attendance = $conn->query("SELECT * FROM attendance WHERE student_id='{$current_user['id']}' AND date=CURDATE()");
                    if ($today_attendance->num_rows == 0):
                    ?>
                        <div style="text-align: center; margin-bottom: 1rem;">
                            <a href="?check_in=<?php echo date('Y-m-d'); ?>" class="btn btn-primary">
                                <i class="fas fa-check-circle"></i> تسجيل حضور اليوم
                            </a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
                
                <!-- جدول الحضور -->
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background: var(--bg-primary);">
                                <th style="padding: 0.75rem; text-align: right;">التاريخ</th>
                                <th style="padding: 0.75rem; text-align: right;">الحالة</th>
                                <th style="padding: 0.75rem; text-align: right;">وقت الحضور</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $attendances = $conn->query("SELECT * FROM attendance WHERE student_id='{$current_user['id']}' ORDER BY date DESC LIMIT 30");
                            while ($att = $attendances->fetch_assoc()):
                            ?>
                                <tr style="border-bottom: 1px solid var(--border-color);">
                                    <td style="padding: 0.75rem;"><?php echo $att['date']; ?></td>
                                    <td style="padding: 0.75rem;">
                                        <?php if ($att['status'] == 'present'): ?>
                                            <span style="color: var(--secondary);"><i class="fas fa-check-circle"></i> حاضر</span>
                                        <?php elseif ($att['status'] == 'late'): ?>
                                            <span style="color: var(--warning);"><i class="fas fa-clock"></i> متأخر</span>
                                        <?php else: ?>
                                            <span style="color: var(--danger);"><i class="fas fa-times-circle"></i> غائب</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.75rem;"><?php echo $att['check_in_time']; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- مودال إضافة كتاب -->
    <div id="bookModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-book"></i> إضافة كتاب</h3>
                <span class="modal-close" onclick="closeModal('book')">&times;</span>
            </div>
            <form method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="form-label">عنوان الكتاب</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">المؤلف</label>
                    <input type="text" name="author" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">الوصف</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">التصنيف</label>
                    <input type="text" name="category" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">ملف الكتاب</label>
                    <input type="file" name="book_file" class="form-control" accept=".pdf" required>
                </div>
                <div class="form-group">
                    <label class="form-label">صورة الغلاف</label>
                    <input type="file" name="cover_image" class="form-control" accept="image/*">
                </div>
                <button type="submit" name="upload_book" class="btn btn-primary btn-block">
                    <i class="fas fa-upload"></i> رفع الكتاب
                </button>
            </form>
        </div>
    </div>

    <!-- مودال مشروع جديد -->
    <div id="projectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-project-diagram"></i> مشروع جديد</h3>
                <span class="modal-close" onclick="closeModal('project')">&times;</span>
            </div>
            <form method="post">
                <div class="form-group">
                    <label class="form-label">عنوان المشروع</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">الوصف</label>
                    <textarea name="description" class="form-control" rows="3" required></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">تاريخ التسليم</label>
                    <input type="date" name="deadline" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">أقصى عدد للفريق</label>
                    <input type="number" name="max_team_size" class="form-control" value="5" min="1" max="10">
                </div>
                <button type="submit" name="create_project" class="btn btn-primary btn-block">
                    <i class="fas fa-plus"></i> إنشاء المشروع
                </button>
            </form>
        </div>
    </div>

    <!-- مودال موضوع جديد في المنتدى -->
    <div id="topicModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-comment"></i> موضوع جديد</h3>
                <span class="modal-close" onclick="closeModal('topic')">&times;</span>
            </div>
            <form method="post">
                <div class="form-group">
                    <label class="form-label">عنوان الموضوع</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">المحتوى</label>
                    <textarea name="content" class="form-control" rows="5" required></textarea>
                </div>
                <button type="submit" name="create_topic" class="btn btn-primary btn-block">
                    <i class="fas fa-paper-plane"></i> نشر
                </button>
            </form>
        </div>
    </div>

    <!-- مودال مذكرة جديدة -->
    <div id="noteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-sticky-note"></i> مذكرة جديدة</h3>
                <span class="modal-close" onclick="closeModal('note')">&times;</span>
            </div>
            <form method="post">
                <div class="form-group">
                    <label class="form-label">العنوان</label>
                    <input type="text" name="title" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">المحتوى</label>
                    <textarea name="content" class="form-control" rows="5" required></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">اللون</label>
                    <input type="color" name="color" class="form-control" value="#fff9c4">
                </div>
                <div class="form-group">
                    <label class="form-label">تذكير (اختياري)</label>
                    <input type="datetime-local" name="reminder" class="form-control">
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_important"> مهمة
                    </label>
                </div>
                <button type="submit" name="add_note" class="btn btn-primary btn-block">
                    <i class="fas fa-save"></i> حفظ
                </button>
            </form>
        </div>
    </div>

    <!-- مودال تسليم واجب -->
    <div id="homeworkModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-upload"></i> تسليم الواجب</h3>
                <span class="modal-close" onclick="closeModal('homework')">&times;</span>
            </div>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="homework_id" id="homeworkId">
                <div class="form-group">
                    <label class="form-label">رفع الملف</label>
                    <input type="file" name="homework_file" class="form-control" accept=".pdf,.doc,.docx,.jpg,.png" required>
                    <small style="opacity: 0.7;">PDF, Word, صور فقط</small>
                </div>
                <button type="submit" name="submit_homework" class="btn btn-primary btn-block">
                    <i class="fas fa-paper-plane"></i> تسليم
                </button>
            </form>
        </div>
    </div>

    <script>
    let currentModal = null;
    
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        if (sidebar && overlay) {
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
            document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768) {
                    const sidebar = document.querySelector('.sidebar');
                    const overlay = document.getElementById('sidebarOverlay');
                    if (sidebar?.classList.contains('active')) {
                        sidebar.classList.remove('active');
                        overlay?.classList.remove('active');
                        document.body.style.overflow = '';
                    }
                }
            });
        });
    });
    
    function openModal(type) {
        closeAllModals();
        const modal = document.getElementById(type + 'Modal');
        if (modal) {
            modal.style.display = 'flex';
            currentModal = modal;
        }
    }
    
    function closeModal(type) {
        const modal = document.getElementById(type + 'Modal');
        if (modal) {
            modal.style.display = 'none';
            currentModal = null;
        }
    }
    
    function closeAllModals() {
        document.querySelectorAll('.modal').forEach(m => m.style.display = 'none');
    }
    
    // إغلاق المودال عند الضغط خارجها
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
            currentModal = null;
        }
    }
    
    // دوال الإشعارات
    function toggleNotifications() {
        const dropdown = document.getElementById('notificationDropdown');
        if (dropdown.style.display === 'block') {
            dropdown.style.display = 'none';
        } else {
            dropdown.style.display = 'block';
            loadNotifications();
        }
    }
    
    function loadNotifications() {
        fetch('index.php?get_notifications=1')
            .then(response => response.json())
            .then(notifications => {
                const list = document.getElementById('notificationsList');
                if (notifications.length === 0) {
                    list.innerHTML = '<div style="padding: 1rem; text-align: center;">لا توجد إشعارات</div>';
                } else {
                    list.innerHTML = '';
                    notifications.forEach(notif => {
                        const div = document.createElement('div');
                        div.className = 'notification-item';
                        div.innerHTML = `
                            <div style="display: flex; gap: 0.5rem;">
                                <i class="fas ${notif.type === 'message' ? 'fa-envelope' : 
                                                   notif.type === 'homework' ? 'fa-tasks' : 
                                                   notif.type === 'video' ? 'fa-video' : 
                                                   notif.type === 'badge' ? 'fa-star' : 
                                                   'fa-bell'}" 
                                   style="color: var(--primary);"></i>
                                <div style="flex: 1;">
                                    <p>${notif.content}</p>
                                    <small style="opacity: 0.7;">${notif.created_at}</small>
                                </div>
                            </div>
                        `;
                        div.onclick = () => {
                            if (notif.link) {
                                window.location.href = notif.link;
                            }
                        };
                        list.appendChild(div);
                    });
                }
            });
    }
    
    // تحميل الإشعارات كل 30 ثانية
    setInterval(() => {
        if (document.getElementById('notificationDropdown').style.display === 'block') {
            loadNotifications();
        }
    }, 30000);
    
    // دوال المذكرات
    function editNote(noteId) {
        // هتفتح مودال تعديل
    }
    
    function deleteNote(noteId) {
        if (confirm('هل أنت متأكد من حذف هذه المذكرة؟')) {
            window.location.href = '?delete_note=' + noteId;
        }
    }
    
    // دوال المنتدى
    function viewTopic(topicId) {
        window.location.href = '?topic=' + topicId;
    }
    
    // دوال المشاريع
    function viewProject(projectId) {
        window.location.href = '?project=' + projectId;
    }
    
    // دوال الدروس
    function openLesson(lessonId) {
        // هتفتح الدرس كامل
    }
    
    // دوال الواجبات
    function openHomeworkModal(homeworkId) {
        document.getElementById('homeworkId').value = homeworkId;
        openModal('homework');
    }
    
    // تحميل أولي للإشعارات
    document.addEventListener('DOMContentLoaded', function() {
        // أي إجراءات بعد تحميل الصفحة
    });
    
    // التمرير للعنصر المطلوب
    if (window.location.hash) {
        setTimeout(() => {
            const element = document.querySelector(window.location.hash);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth' });
            }
        }, 500);
    }
    </script>

<?php endif; ?>

</body>
</html>
