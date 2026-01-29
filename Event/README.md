# Event Management System

A comprehensive event management system built with HTML, CSS, JavaScript (frontend) and PHP (backend) with MySQL database.

## Features

- **Event Management**: Create, edit, delete, and manage events
- **Participant Registration**: Users can register for events
- **Task Tracking**: Create and assign tasks for events
- **Notifications**: Real-time notifications for users
- **User Roles**: Admin, Organizer, and Participant roles
- **Dashboard**: Overview of events, tasks, and registrations
- **AI Smart Planner**: Auto-assign vendors/services based on event type, budget, and preferences

## Requirements

- XAMPP (or any PHP/MySQL server)
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Modern web browser

## Installation

1. **Clone or extract the project** to your XAMPP htdocs folder:
   ```
   C:\xampp\htdocs\Event
   ```

2. **Create the database**:
   - Open phpMyAdmin (http://localhost/phpmyadmin)
   - Import the SQL file: `database/schema.sql`
   - Or run the SQL commands manually
   - (If upgrading) re-run the latest schema to create vendor/service tables for AI planner

3. **Setup admin password** (Recommended):
   - Run `setup.php` in your browser: `http://localhost/Event/setup.php`
   - This will generate and set the correct password hash for the admin user
   - Or manually update the password hash in the database

4. **Configure database connection** (if needed):
   - Edit `config/config.php` to match your database settings:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_USER', 'root');
     define('DB_PASS', '');
     define('DB_NAME', 'event_management');
     ```

5. **Start XAMPP**:
   - Start Apache
   - Start MySQL

6. **Access the application**:
   - Open your browser and go to: `http://localhost/Event/`

## Default Login Credentials

- **Username**: admin
- **Password**: admin123
- **Role**: Admin

## User Roles

### Admin
- Full access to all features
- Can create, edit, and delete events
- Can manage all tasks
- Can view all registrations

### Organizer
- Can create and manage their own events
- Can create and assign tasks
- Can view registrations for their events

### Participant
- Can view published events
- Can register for events
- Can view assigned tasks
- Can manage their own registrations

## Project Structure

```
Event/
├── api/                 # PHP API endpoints
│   ├── auth.php        # Authentication
│   ├── events.php      # Event management
│   ├── tasks.php       # Task management
│   ├── registrations.php # Registration management
│   ├── notifications.php # Notification management
│   └── users.php       # User management
├── assets/
│   ├── css/
│   │   └── style.css   # Main stylesheet
│   └── js/
│       ├── auth.js     # Authentication JavaScript
│       └── app.js      # Main application JavaScript
├── config/
│   ├── config.php      # Configuration
│   └── db.php          # Database class
├── database/
│   └── schema.sql      # Database schema
├── index.php           # Main dashboard
├── login.html          # Login/Register page
└── README.md           # This file
```

## API Endpoints

### Authentication (`api/auth.php`)
- `POST action=login` - User login
- `POST action=register` - User registration
- `GET action=check` - Check authentication status
- `POST action=logout` - User logout

### Events (`api/events.php`)
- `GET action=list` - List all events
- `GET action=get&id={id}` - Get event details
- `POST action=create` - Create new event
- `POST action=update` - Update event
- `POST action=delete` - Delete event

### Tasks (`api/tasks.php`)
- `GET action=list` - List tasks
- `GET action=get&id={id}` - Get task details
- `POST action=create` - Create new task
- `POST action=update` - Update task
- `POST action=delete` - Delete task

### Registrations (`api/registrations.php`)
- `GET action=list` - List registrations
- `POST action=register` - Register for event
- `POST action=cancel` - Cancel registration
- `POST action=update_status` - Update registration status

### Notifications (`api/notifications.php`)
- `GET action=list` - List notifications
- `GET action=unread_count` - Get unread count
- `POST action=mark_read` - Mark notification as read
- `POST action=delete` - Delete notification

### Smart Services (`api/services.php`)
- `GET action=vendors` - List vendor catalog (optional `category`)
- `GET action=allocations&event_id={id}` - Current AI allocations for an event
- `POST action=allocate` - Generate smart vendor assignments for an event (admin/organizer)

## Usage

1. **Login/Register**: 
   - New users can register
   - Existing users can login

2. **Create Events** (Admin/Organizer):
   - Click "Create Event" button
   - Fill in event details
   - Set status to "Published" to make it visible to participants

3. **Register for Events** (Participant):
   - Browse available events
   - Click "Register" button
   - View your registrations in "My Registrations"

4. **Manage Tasks** (Admin/Organizer):
   - Create tasks for events
   - Assign tasks to users
   - Track task progress

5. **View Notifications**:
   - Check notification badge in navigation
   - Click on notifications to mark as read

## Security Features

- Password hashing using PHP `password_hash()`
- SQL injection prevention using prepared statements
- Session-based authentication
- Role-based access control
- Input validation and sanitization

## Browser Support

- Chrome (latest)
- Firefox (latest)
- Edge (latest)
- Safari (latest)

## Troubleshooting

1. **Database connection error**:
   - Check if MySQL is running
   - Verify database credentials in `config/config.php`
   - Ensure database exists

2. **404 errors**:
   - Check Apache is running
   - Verify file paths are correct
   - Check `.htaccess` if using URL rewriting

3. **Session issues**:
   - Clear browser cookies
   - Check PHP session configuration

## Development

To extend the system:

1. **Add new features**: Create new API endpoints in `api/` folder
2. **Modify UI**: Edit HTML in `index.php` and styles in `assets/css/style.css`
3. **Add functionality**: Extend JavaScript in `assets/js/app.js`

## License

This project is open source and available for educational purposes.

## Support

For issues or questions, please check the code comments or refer to the PHP/MySQL documentation.

