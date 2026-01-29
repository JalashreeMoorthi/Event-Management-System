// Main Application JavaScript

let currentUser = null;
let currentRole = null;
let eventsCache = [];

// Initialize app
document.addEventListener('DOMContentLoaded', function() {
    checkAuth();
    setupNavigation();
    setupEventHandlers();
    setupFeedbackHandlers();
    loadDashboard();
    
    // Check notifications every 30 seconds
    setInterval(checkNotifications, 30000);
});

// Check authentication
async function checkAuth() {
    try {
        const response = await fetch('api/auth.php?action=check');
        const data = await response.json();
        
        if (!data.logged_in) {
            window.location.href = 'login.html';
            return;
        }
        
        currentUser = data.user;
        currentRole = data.user.role;
        
        // Show/hide buttons based on role
        if (currentRole === 'admin' || currentRole === 'organizer') {
            document.getElementById('create-event-btn').style.display = 'block';
            document.getElementById('create-task-btn').style.display = 'block';
        }
    } catch (error) {
        console.error('Auth check error:', error);
        window.location.href = 'login.html';
    }
}

// Setup navigation
function setupNavigation() {
    const navLinks = document.querySelectorAll('.nav-link');
    navLinks.forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const page = link.getAttribute('data-page');
            switchPage(page);
            
            // Update active state
            navLinks.forEach(l => l.classList.remove('active'));
            link.classList.add('active');
        });
    });

    // Logout button
    document.getElementById('logout-btn').addEventListener('click', async () => {
        try {
            await fetch('api/auth.php?action=logout');
            window.location.href = 'login.html';
        } catch (error) {
            console.error('Logout error:', error);
        }
    });
}

// Switch pages
function switchPage(pageName) {
    const pages = document.querySelectorAll('.page');
    pages.forEach(page => page.classList.remove('active'));
    
    const targetPage = document.getElementById(`${pageName}-page`);
    if (targetPage) {
        targetPage.classList.add('active');
        
        // Load page data
        switch(pageName) {
            case 'dashboard':
                loadDashboard();
                break;
            case 'events':
                loadEvents();
                break;
            case 'tasks':
                loadTasks();
                break;
            case 'registrations':
                loadRegistrations();
                break;
            case 'notifications':
                loadNotifications();
                break;
        }
    }
}

// Setup event handlers
function setupEventHandlers() {
    // Event modal
    document.getElementById('create-event-btn').addEventListener('click', () => {
        openEventModal();
    });

    document.getElementById('event-form').addEventListener('submit', handleEventSubmit);
    
    // Task modal
    document.getElementById('create-task-btn').addEventListener('click', () => {
        openTaskModal();
    });

    document.getElementById('task-form').addEventListener('submit', handleTaskSubmit);
    
    // Task filter
    document.getElementById('task-event-filter').addEventListener('change', (e) => {
        loadTasks(e.target.value);
    });
    
    // Notifications
    document.getElementById('mark-all-read-btn').addEventListener('click', markAllNotificationsRead);
    
    // Modal close buttons
    document.querySelectorAll('.close').forEach(btn => {
        btn.addEventListener('click', function() {
            const modal = this.closest('.modal');
            closeModal(modal.id);
        });
    });
    
    // Close modal on outside click
    window.addEventListener('click', (e) => {
        if (e.target.classList.contains('modal')) {
            closeModal(e.target.id);
        }
    });
}

// Dashboard
async function loadDashboard() {
    try {
        // Load stats
        const [eventsRes, registrationsRes, tasksRes, notifRes] = await Promise.all([
            fetch('api/events.php?action=list'),
            fetch('api/registrations.php?action=list'),
            fetch('api/tasks.php?action=list'),
            fetch('api/notifications.php?action=unread_count')
        ]);

        const eventsData = await eventsRes.json();
        const registrationsData = await registrationsRes.json();
        const tasksData = await tasksRes.json();
        const notifData = await notifRes.json();

        // Update stats
        document.getElementById('total-events').textContent = eventsData.events?.length || 0;
        document.getElementById('my-registrations').textContent = registrationsData.registrations?.length || 0;
        document.getElementById('my-tasks').textContent = tasksData.tasks?.length || 0;
        document.getElementById('unread-notifications').textContent = notifData.count || 0;

        // Load upcoming events
        const upcomingEvents = (eventsData.events || [])
            .filter(e => new Date(e.start_date) > new Date())
            .slice(0, 5);
        displayUpcomingEvents(upcomingEvents);

        // Load recent tasks
        const recentTasks = (tasksData.tasks || [])
            .filter(t => t.status !== 'completed')
            .slice(0, 5);
        displayRecentTasks(recentTasks);
    } catch (error) {
        console.error('Dashboard load error:', error);
    }
}

function displayUpcomingEvents(events) {
    const container = document.getElementById('upcoming-events');
    if (events.length === 0) {
        container.innerHTML = '<p class="text-muted">No upcoming events</p>';
        return;
    }
    
    container.innerHTML = events.map(event => `
        <div class="event-card">
            <h3>${escapeHtml(event.title)}</h3>
            <div class="event-meta">
                <strong>Date:</strong> ${formatDateTime(event.start_date)}<br>
                <strong>Location:</strong> ${escapeHtml(event.location || 'TBA')}
            </div>
        </div>
    `).join('');
}

function displayRecentTasks(tasks) {
    const container = document.getElementById('recent-tasks');
    if (tasks.length === 0) {
        container.innerHTML = '<p class="text-muted">No pending tasks</p>';
        return;
    }
    
    container.innerHTML = tasks.map(task => `
        <div class="task-card ${task.priority}-priority">
            <div class="task-title">${escapeHtml(task.title)}</div>
            <div class="task-meta">
                <strong>Event:</strong> ${escapeHtml(task.event_title)}<br>
                <strong>Due:</strong> ${task.due_date ? formatDateTime(task.due_date) : 'No due date'}
            </div>
        </div>
    `).join('');
}

// Events
async function loadEvents() {
    try {
        const response = await fetch('api/events.php?action=list');
        const data = await response.json();
        
        if (data.success) {
            // Ensure registration_status is properly set
            eventsCache = (data.events || []).map(event => ({
                ...event,
                registration_status: event.registration_status || null
            }));
            displayEvents(eventsCache);
            
            // If on dashboard, update the events count
            if (document.getElementById('total-events')) {
                document.getElementById('total-events').textContent = eventsCache.length;
            }
        } else {
            console.error('Failed to load events:', data.message);
            alert('Failed to load events: ' + (data.message || 'Unknown error'));
        }
    } catch (error) {
        console.error('Error loading events:', error);
        alert('Error loading events. Please check console for details.');
    }
}

async function displayEvents(events) {
    const container = document.getElementById('events-list');
    
    if (events.length === 0) {
        container.innerHTML = '<p>No events found</p>';
        return;
    }
    
    // Check feedback eligibility and service allocations for each event
    const eventsWithDetails = await Promise.all(events.map(async (event) => {
        const eventEndDate = new Date(event.end_date);
        const now = new Date();
        const isCompleted = event.status === 'completed' || eventEndDate < now;
        
        let canProvideFeedback = false;
        let hasFeedback = false;
        let hasAllocations = false;
        
        // Check feedback eligibility for participants
        if (currentRole === 'participant' && event.registration_status === 'confirmed' && isCompleted) {
            try {
                const checkRes = await fetch(`api/feedback.php?action=check&event_id=${event.id}`);
                const checkData = await checkRes.json();
                if (checkData.success) {
                    canProvideFeedback = checkData.can_provide;
                    hasFeedback = checkData.has_feedback;
                }
            } catch (error) {
                console.error('Feedback check error:', error);
            }
        }
        
        // Check if event has service allocations (for organizers/admins)
        if (currentRole === 'admin' || currentRole === 'organizer') {
            try {
                const allocRes = await fetch(`api/services.php?action=allocations&event_id=${event.id}`);
                const allocData = await allocRes.json();
                if (allocData.success && allocData.allocations && allocData.allocations.length > 0) {
                    hasAllocations = true;
                }
            } catch (error) {
                console.error('Allocations check error:', error);
            }
        }
        
        return { ...event, canProvideFeedback, hasFeedback, hasAllocations, isCompleted };
    }));
    
    container.innerHTML = eventsWithDetails.map(event => `
        <div class="event-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="event-status ${event.status} text-capitalize">${event.status}</span>
                ${(currentRole === 'admin' || currentRole === 'organizer') ? `
                    <span class="badge bg-${event.registration_count >= event.max_participants ? 'danger' : 'success'}">
                        ${event.registration_count || 0}/${event.max_participants || '∞'} Participants
                    </span>
                ` : ''}
            </div>
            <h3>${escapeHtml(event.title)}</h3>
            <div class="event-meta">
                <strong>Organizer:</strong> ${escapeHtml(event.organizer_name)}<br>
                <strong>Start:</strong> ${formatDateTime(event.start_date)}<br>
                <strong>End:</strong> ${formatDateTime(event.end_date)}<br>
                <strong>Location:</strong> ${escapeHtml(event.location || 'TBA')}<br>
                <strong>Participants:</strong> ${event.registered_count || 0}${event.max_participants > 0 ? ` / ${event.max_participants}` : ''}
            </div>
            <div class="event-description">${escapeHtml(event.description || 'No description')}</div>
            <div class="event-actions">
                ${(currentRole === 'admin' || currentRole === 'organizer') ? `
                    <button class="btn btn-primary btn-sm" onclick="editEvent(${event.id})">Edit</button>
                    <button class="btn btn-danger btn-sm" onclick="deleteEvent(${event.id})">Delete</button>
                    <button class="btn btn-info btn-sm" onclick="viewServiceAllocations(${event.id}, '${escapeHtml(event.title)}')">
                        ${event.hasAllocations ? 'View Allocations' : 'View Allocations'}
                    </button>
                ` : ''}
                ${currentRole === 'participant' && (!event.registration_status || event.registration_status === 'cancelled') ? `
                    <button class="btn btn-success btn-sm" onclick="registerForEvent(${event.id})">
                        <i class="bi bi-plus-circle"></i> Register
                    </button>
                ` : ''}
                ${event.registration_status === 'confirmed' ? `
                    <button class="btn btn-outline-success btn-sm" disabled>
                        <i class="bi bi-check-circle-fill"></i> Registered
                    </button>
                    <button class="btn btn-outline-danger btn-sm ms-1" onclick="cancelRegistration(${event.id})">
                        <i class="bi bi-x-circle"></i> Cancel
                    </button>
                ` : ''}
                ${event.canProvideFeedback ? `
                    <button class="btn btn-primary btn-sm" onclick="openFeedbackModal(${event.id}, '${escapeHtml(event.title)}', ${event.hasFeedback})">
                        ${event.hasFeedback ? 'Update Feedback' : 'Provide Feedback'}
                    </button>
                ` : ''}
            </div>
        </div>
    `).join('');
}

function openEventModal(eventId = null) {
    const modal = document.getElementById('event-modal');
    const form = document.getElementById('event-form');
    const title = document.getElementById('event-modal-title');
    
    if (eventId) {
        title.textContent = 'Edit Event';
        loadEventData(eventId);
    } else {
        title.textContent = 'Create Event';
        form.reset();
        document.getElementById('event-id').value = '';
        // Set default status to 'published' for new events
        document.getElementById('event-status').value = 'published';
        document.getElementById('event-type').value = 'general';
        document.getElementById('event-budget').value = '';
        document.getElementById('event-preferences').value = '';
    }
    
    modal.style.display = 'block';
}

async function loadEventData(eventId) {
    try {
        const response = await fetch(`api/events.php?action=get&id=${eventId}`);
        const data = await response.json();
        
        if (data.success) {
            const event = data.event;
            document.getElementById('event-id').value = event.id;
            document.getElementById('event-title').value = event.title;
            document.getElementById('event-description').value = event.description || '';
            document.getElementById('event-start-date').value = formatDateTimeLocal(event.start_date);
            document.getElementById('event-end-date').value = formatDateTimeLocal(event.end_date);
            document.getElementById('event-location').value = event.location || '';
            document.getElementById('event-max-participants').value = event.max_participants || '';
            document.getElementById('event-status').value = event.status;
            document.getElementById('event-type').value = event.event_type || 'general';
            document.getElementById('event-budget').value = event.budget || '';
            if (event.preferences) {
                let prefs = event.preferences;
                if (typeof prefs === 'string') {
                    try { prefs = JSON.parse(prefs); } catch (_) {}
                }
                document.getElementById('event-preferences').value = Array.isArray(prefs) ? prefs.join(', ') : prefs;
            } else {
                document.getElementById('event-preferences').value = '';
            }
        }
    } catch (error) {
        console.error('Load event error:', error);
    }
}

async function handleEventSubmit(e) {
    e.preventDefault();
    
    const formData = new FormData();
    const eventId = document.getElementById('event-id').value;
    
    formData.append('action', eventId ? 'update' : 'create');
    if (eventId) formData.append('id', eventId);
    formData.append('title', document.getElementById('event-title').value);
    formData.append('description', document.getElementById('event-description').value);
    formData.append('start_date', document.getElementById('event-start-date').value);
    formData.append('end_date', document.getElementById('event-end-date').value);
    formData.append('location', document.getElementById('event-location').value);
    formData.append('max_participants', document.getElementById('event-max-participants').value);
    formData.append('event_type', document.getElementById('event-type').value);
    formData.append('budget', document.getElementById('event-budget').value);
    formData.append('preferences', document.getElementById('event-preferences').value);
    formData.append('status', document.getElementById('event-status').value);
    
    try {
        const response = await fetch('api/events.php', {
            method: 'POST',
            body: formData
        });
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        
        if (data.success) {
            closeModal('event-modal');
            loadEvents();
            if (document.getElementById('dashboard-page').classList.contains('active')) {
                loadDashboard();
            }
            alert('Event saved successfully!');
        } else {
            alert(data.message || 'Failed to save event');
        }
    } catch (error) {
        console.error('Event save error:', error);
        alert('An error occurred: ' + error.message + '. Please check the browser console for details.');
    }
}

async function editEvent(eventId) {
    openEventModal(eventId);
}

async function deleteEvent(eventId) {
    if (!confirm('Are you sure you want to delete this event?')) return;
    
    try {
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', eventId);
        
        const response = await fetch('api/events.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            loadEvents();
            if (document.getElementById('dashboard-page').classList.contains('active')) {
                loadDashboard();
            }
            alert('Event deleted successfully!');
        } else {
            alert(data.message || 'Failed to delete event');
        }
    } catch (error) {
        console.error('Delete event error:', error);
        alert('An error occurred');
    }
}

async function registerForEvent(eventId) {
    try {
        // Show loading state
        const registerBtn = document.querySelector(`button[onclick="registerForEvent(${eventId})"]`);
        const originalText = registerBtn ? registerBtn.innerHTML : 'Register';
        if (registerBtn) {
            registerBtn.disabled = true;
            registerBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Registering...';
        }

        const formData = new FormData();
        formData.append('action', 'register');
        formData.append('event_id', eventId);
        
        const response = await fetch('api/registrations.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Show success message
            if (registerBtn) {
                registerBtn.innerHTML = '<i class="bi bi-check-circle-fill"></i> Registered';
                registerBtn.classList.remove('btn-success');
                registerBtn.classList.add('btn-outline-success');
                setTimeout(() => {
                    registerBtn.innerHTML = originalText;
                    registerBtn.disabled = false;
                }, 2000);
            }
            
            // Show toast notification
            showToast('Success', 'You have been registered for this event!', 'success');
            
            // Reload events and dashboard
            await Promise.all([loadEvents(), loadDashboard()]);
        } else {
            // Show error message
            showToast('Registration Failed', data.message || 'Failed to register for the event', 'error');
            if (registerBtn) {
                registerBtn.innerHTML = originalText;
                registerBtn.disabled = false;
            }
        }
    } catch (error) {
        console.error('Registration error:', error);
        showToast('Error', 'An error occurred while processing your request', 'error');
        
        // Reset button state
        const registerBtn = document.querySelector(`button[onclick="registerForEvent(${eventId})"]`);
        if (registerBtn) {
            registerBtn.innerHTML = originalText;
            registerBtn.disabled = false;
        }
    }
}

async function cancelRegistration(eventId) {
    // First get the registration ID
    try {
        const response = await fetch('api/registrations.php?action=list');
        const data = await response.json();
        
        if (data.success) {
            const registration = data.registrations.find(r => r.event_id == eventId);
            if (registration) {
                if (!confirm('Are you sure you want to cancel your registration?')) return;
                
                const formData = new FormData();
                formData.append('action', 'cancel');
                formData.append('id', registration.id);
                
                const cancelRes = await fetch('api/registrations.php', {
                    method: 'POST',
                    body: formData
                });
                
                const cancelData = await cancelRes.json();
                
                if (cancelData.success) {
                    alert('Registration cancelled');
                    loadEvents();
                    loadDashboard();
                } else {
                    alert(cancelData.message || 'Failed to cancel registration');
                }
            }
        }
    } catch (error) {
        console.error('Cancel registration error:', error);
        alert('An error occurred');
    }
}

// Tasks
async function loadTasks(eventId = '') {
    try {
        const url = eventId ? `api/tasks.php?action=list&event_id=${eventId}` : 'api/tasks.php?action=list';
        const response = await fetch(url);
        const data = await response.json();
        
        if (data.success) {
            displayTasks(data.tasks);
            
            // Update event filter options
            if (!eventId) {
                updateTaskEventFilter(data.tasks);
            }
        }
    } catch (error) {
        console.error('Tasks load error:', error);
    }
}

function displayTasks(tasks) {
    const container = document.getElementById('tasks-list');
    
    if (tasks.length === 0) {
        container.innerHTML = '<p>No tasks found</p>';
        return;
    }
    
    container.innerHTML = tasks.map(task => `
        <div class="task-card ${task.priority}-priority">
            <div class="task-header">
                <div>
                    <div class="task-title">${escapeHtml(task.title)}</div>
                    <div class="task-meta">
                        <strong>Event:</strong> ${escapeHtml(task.event_title)}<br>
                        <strong>Assigned to:</strong> ${escapeHtml(task.assigned_to_name || 'Unassigned')}<br>
                        <strong>Due:</strong> ${task.due_date ? formatDateTime(task.due_date) : 'No due date'}<br>
                        <strong>Status:</strong> ${task.status.replace('_', ' ')} | <strong>Priority:</strong> ${task.priority}
                    </div>
                </div>
            </div>
            ${task.description ? `<p>${escapeHtml(task.description)}</p>` : ''}
            <div class="task-actions">
                ${(currentRole === 'admin' || currentRole === 'organizer') ? `
                    <button class="btn btn-primary btn-sm" onclick="editTask(${task.id})">Edit</button>
                    <button class="btn btn-danger btn-sm" onclick="deleteTask(${task.id})">Delete</button>
                ` : ''}
                ${task.assigned_to == currentUser.id ? `
                    <button class="btn btn-success btn-sm" onclick="updateTaskStatus(${task.id}, 'completed')">Mark Complete</button>
                ` : ''}
            </div>
        </div>
    `).join('');
}

async function updateTaskEventFilter(tasks) {
    const eventIds = [...new Set(tasks.map(t => ({ id: t.event_id, title: t.event_title })))];
    const select = document.getElementById('task-event-filter');
    
    // Keep "All Events" option
    const allOption = select.querySelector('option[value=""]');
    select.innerHTML = '';
    select.appendChild(allOption);
    
    eventIds.forEach(event => {
        const option = document.createElement('option');
        option.value = event.id;
        option.textContent = event.title;
        select.appendChild(option);
    });
}

async function openTaskModal(taskId = null) {
    const modal = document.getElementById('task-modal');
    const form = document.getElementById('task-form');
    const title = document.getElementById('task-modal-title');
    
    // Load events for dropdown
    await loadEventsForTask();
    
    if (taskId) {
        title.textContent = 'Edit Task';
        await loadTaskData(taskId);
    } else {
        title.textContent = 'Create Task';
        form.reset();
        document.getElementById('task-id').value = '';
    }
    
    modal.style.display = 'block';
}

async function loadEventsForTask() {
    try {
        const response = await fetch('api/events.php?action=list');
        const data = await response.json();
        
        if (data.success) {
            const select = document.getElementById('task-event-id');
            select.innerHTML = '<option value="">Select Event</option>';
            data.events.forEach(event => {
                const option = document.createElement('option');
                option.value = event.id;
                option.textContent = event.title;
                select.appendChild(option);
            });
        }
        
        // Load users for assignment
        const usersRes = await fetch('api/users.php?action=list');
        const usersData = await usersRes.json();
        
        if (usersData.success) {
            const assignSelect = document.getElementById('task-assigned-to');
            assignSelect.innerHTML = '<option value="">Unassigned</option>';
            usersData.users.forEach(user => {
                const option = document.createElement('option');
                option.value = user.id;
                option.textContent = user.full_name;
                assignSelect.appendChild(option);
            });
        }
    } catch (error) {
        console.error('Load events/users error:', error);
    }
}

async function loadTaskData(taskId) {
    try {
        const response = await fetch(`api/tasks.php?action=get&id=${taskId}`);
        const data = await response.json();
        
        if (data.success) {
            const task = data.task;
            document.getElementById('task-id').value = task.id;
            document.getElementById('task-event-id').value = task.event_id;
            document.getElementById('task-title').value = task.title;
            document.getElementById('task-description').value = task.description || '';
            document.getElementById('task-assigned-to').value = task.assigned_to || '';
            document.getElementById('task-priority').value = task.priority;
            document.getElementById('task-status').value = task.status;
            document.getElementById('task-due-date').value = task.due_date ? formatDateTimeLocal(task.due_date) : '';
        }
    } catch (error) {
        console.error('Load task error:', error);
    }
}

async function handleTaskSubmit(e) {
    e.preventDefault();
    
    const formData = new FormData();
    const taskId = document.getElementById('task-id').value;
    
    formData.append('action', taskId ? 'update' : 'create');
    if (taskId) formData.append('id', taskId);
    formData.append('event_id', document.getElementById('task-event-id').value);
    formData.append('title', document.getElementById('task-title').value);
    formData.append('description', document.getElementById('task-description').value);
    formData.append('assigned_to', document.getElementById('task-assigned-to').value);
    formData.append('priority', document.getElementById('task-priority').value);
    formData.append('status', document.getElementById('task-status').value);
    formData.append('due_date', document.getElementById('task-due-date').value);
    
    try {
        const response = await fetch('api/tasks.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            closeModal('task-modal');
            loadTasks();
            if (document.getElementById('dashboard-page').classList.contains('active')) {
                loadDashboard();
            }
            alert('Task saved successfully!');
        } else {
            alert(data.message || 'Failed to save task');
        }
    } catch (error) {
        console.error('Task save error:', error);
        alert('An error occurred');
    }
}

async function editTask(taskId) {
    await openTaskModal(taskId);
}

async function deleteTask(taskId) {
    if (!confirm('Are you sure you want to delete this task?')) return;
    
    try {
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', taskId);
        
        const response = await fetch('api/tasks.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            loadTasks();
            if (document.getElementById('dashboard-page').classList.contains('active')) {
                loadDashboard();
            }
            alert('Task deleted successfully!');
        } else {
            alert(data.message || 'Failed to delete task');
        }
    } catch (error) {
        console.error('Delete task error:', error);
        alert('An error occurred');
    }
}

async function updateTaskStatus(taskId, status) {
    try {
        // Get current task data
        const getRes = await fetch(`api/tasks.php?action=get&id=${taskId}`);
        const getData = await getRes.json();
        
        if (!getData.success) {
            alert('Task not found');
            return;
        }
        
        const task = getData.task;
        const formData = new FormData();
        formData.append('action', 'update');
        formData.append('id', taskId);
        formData.append('title', task.title);
        formData.append('description', task.description || '');
        formData.append('assigned_to', task.assigned_to || '');
        formData.append('priority', task.priority);
        formData.append('status', status);
        formData.append('due_date', task.due_date || '');
        
        const response = await fetch('api/tasks.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            loadTasks();
            loadDashboard();
            alert('Task status updated!');
        } else {
            alert(data.message || 'Failed to update task');
        }
    } catch (error) {
        console.error('Update task status error:', error);
        alert('An error occurred');
    }
}

// Registrations
async function loadRegistrations() {
    try {
        const response = await fetch('api/registrations.php?action=list');
        const data = await response.json();
        
        if (data.success) {
            displayRegistrations(data.registrations);
        }
    } catch (error) {
        console.error('Registrations load error:', error);
    }
}

async function displayRegistrations(registrations) {
    const container = document.getElementById('registrations-list');
    
    if (registrations.length === 0) {
        container.innerHTML = '<p>No registrations found</p>';
        return;
    }
    
    // Check feedback status for each registration
    const registrationsWithFeedback = await Promise.all(registrations.map(async (reg) => {
        const eventEndDate = new Date(reg.end_date);
        const now = new Date();
        const isCompleted = reg.event_status === 'completed' || eventEndDate < now;
        
        let canProvideFeedback = false;
        let hasFeedback = false;
        
        if (reg.status === 'confirmed' && isCompleted) {
            try {
                const checkRes = await fetch(`api/feedback.php?action=check&event_id=${reg.event_id}`);
                const checkData = await checkRes.json();
                if (checkData.success) {
                    canProvideFeedback = checkData.can_provide;
                    hasFeedback = checkData.has_feedback;
                }
            } catch (error) {
                console.error('Feedback check error:', error);
            }
        }
        
        return { ...reg, canProvideFeedback, hasFeedback };
    }));
    
    container.innerHTML = registrationsWithFeedback.map(reg => `
        <div class="registration-item">
            <h3>${escapeHtml(reg.title)}</h3>
            <div class="event-meta">
                <strong>Status:</strong> ${reg.status}<br>
                <strong>Registered:</strong> ${formatDateTime(reg.registration_date)}<br>
                <strong>Event Date:</strong> ${formatDateTime(reg.start_date)} - ${formatDateTime(reg.end_date)}<br>
                <strong>Location:</strong> ${escapeHtml(reg.location || 'TBA')}<br>
                <strong>Event Status:</strong> ${reg.event_status}
            </div>
            <div class="registration-actions">
                ${reg.status === 'confirmed' && !reg.canProvideFeedback ? `
                    <button class="btn btn-danger btn-sm" onclick="cancelMyRegistration(${reg.id})">Cancel Registration</button>
                ` : ''}
                ${reg.canProvideFeedback ? `
                    <button class="btn btn-primary btn-sm" onclick="openFeedbackModal(${reg.event_id}, '${escapeHtml(reg.title)}', ${reg.hasFeedback})">
                        ${reg.hasFeedback ? 'Update Feedback' : 'Provide Feedback'}
                    </button>
                ` : ''}
            </div>
        </div>
    `).join('');
}

async function cancelMyRegistration(registrationId) {
    if (!confirm('Are you sure you want to cancel your registration?')) return;
    
    try {
        const formData = new FormData();
        formData.append('action', 'cancel');
        formData.append('id', registrationId);
        
        const response = await fetch('api/registrations.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            loadRegistrations();
            loadDashboard();
            alert('Registration cancelled');
        } else {
            alert(data.message || 'Failed to cancel registration');
        }
    } catch (error) {
        console.error('Cancel registration error:', error);
        alert('An error occurred');
    }
}

// Notifications
async function loadNotifications() {
    try {
        const response = await fetch('api/notifications.php?action=list');
        const data = await response.json();
        
        if (data.success) {
            displayNotifications(data.notifications);
        }
    } catch (error) {
        console.error('Notifications load error:', error);
    }
}

function displayNotifications(notifications) {
    const container = document.getElementById('notifications-list');
    
    if (notifications.length === 0) {
        container.innerHTML = '<p>No notifications</p>';
        return;
    }
    
    container.innerHTML = notifications.map(notif => `
        <div class="notification-item ${notif.is_read ? 'read' : 'unread'}" onclick="markNotificationRead(${notif.id})">
            <h4>${escapeHtml(notif.title)}</h4>
            <p>${escapeHtml(notif.message)}</p>
            <div class="event-meta">
                ${notif.event_title ? `<strong>Event:</strong> ${escapeHtml(notif.event_title)}<br>` : ''}
                <strong>Time:</strong> ${formatDateTime(notif.created_at)}
            </div>
        </div>
    `).join('');
}

async function checkNotifications() {
    try {
        const response = await fetch('api/notifications.php?action=unread_count');
        const data = await response.json();
        
        if (data.success) {
            const badge = document.getElementById('notification-badge');
            if (data.count > 0) {
                badge.textContent = data.count;
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }
    } catch (error) {
        console.error('Check notifications error:', error);
    }
}

async function markNotificationRead(notificationId) {
    try {
        const formData = new FormData();
        formData.append('action', 'mark_read');
        formData.append('id', notificationId);
        
        await fetch('api/notifications.php', {
            method: 'POST',
            body: formData
        });
        
        loadNotifications();
        checkNotifications();
        if (document.getElementById('dashboard-page').classList.contains('active')) {
            loadDashboard();
        }
    } catch (error) {
        console.error('Mark notification read error:', error);
    }
}

async function markAllNotificationsRead() {
    try {
        const formData = new FormData();
        formData.append('action', 'mark_read');
        formData.append('id', 0);
        
        const response = await fetch('api/notifications.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            loadNotifications();
            checkNotifications();
            loadDashboard();
        }
    } catch (error) {
        console.error('Mark all read error:', error);
    }
}

// Smart Planner (AI vendor allocation)
async function loadSmartPlanner() {
    try {
        const eventsRes = await fetch('api/events.php?action=list');
        const data = await eventsRes.json();
        if (!data.success) return;
        eventsCache = data.events || [];
        
        // Populate view-only selector (for all users)
        const viewSelect = document.getElementById('smart-event');
        if (viewSelect) {
            viewSelect.innerHTML = '<option value="">Select event</option>';
            eventsCache.forEach(ev => {
                const opt = document.createElement('option');
                opt.value = ev.id;
                opt.textContent = `${ev.title} (${ev.event_type || 'general'})`;
                viewSelect.appendChild(opt);
            });
        }
        
        // Populate form selector (for organizers/admins)
        const formSelect = document.getElementById('smart-event-form');
        if (formSelect) {
            formSelect.innerHTML = '<option value="">Select event</option>';
            eventsCache.forEach(ev => {
                const opt = document.createElement('option');
                opt.value = ev.id;
                opt.textContent = `${ev.title} (${ev.event_type || 'general'})`;
                formSelect.appendChild(opt);
            });
        }
        
        // Show/hide form based on role - all users can view allocations
        const smartForm = document.getElementById('smart-form');
        if (smartForm) {
            if (currentRole === 'admin' || currentRole === 'organizer') {
                smartForm.style.display = 'block';
            } else {
                smartForm.style.display = 'none';
            }
        }
        
        // Load allocations when event is selected (for all users)
        if (viewSelect && viewSelect.value) {
            loadSmartAllocations(viewSelect.value);
        }
    } catch (error) {
        console.error('Smart planner load error:', error);
    }
}

async function handleSmartPlannerSubmit(e) {
    e.preventDefault();
    const eventId = document.getElementById('smart-event-form') ? document.getElementById('smart-event-form').value : '';
    const eventType = document.getElementById('smart-event-type').value;
    const budget = document.getElementById('smart-budget').value;
    const notes = document.getElementById('smart-notes').value;
    const services = Array.from(document.querySelectorAll('#smart-services input:checked')).map(c => c.value);

    if (!eventId) {
        alert('Please choose an event');
        return;
    }
    
    // Sync the view selector with form selector
    const viewSelect = document.getElementById('smart-event');
    if (viewSelect) {
        viewSelect.value = eventId;
    }

    const formData = new FormData();
    formData.append('action', 'allocate');
    formData.append('event_id', eventId);
    formData.append('event_type', eventType);
    formData.append('budget', budget);
    formData.append('preferred_services', services.join(','));
    formData.append('notes', notes);

    try {
        const response = await fetch('api/services.php', {
            method: 'POST',
            body: formData
        });
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        if (data.success) {
            displaySmartResults(data.allocations || [], data.budget_split || {});
            alert('AI plan generated successfully!');
            // Sync view selector
            const viewSelect = document.getElementById('smart-event');
            if (viewSelect) {
                viewSelect.value = eventId;
            }
        } else {
            alert(data.message || 'Failed to allocate services');
            console.error('Allocation error:', data);
        }
    } catch (error) {
        console.error('Smart planner error:', error);
        alert('An error occurred while generating plan: ' + error.message + '\n\nPlease check:\n1. Database connection\n2. Vendors are available in the database\n3. Event exists and you have permission');
    }
}

async function loadSmartAllocations(eventId) {
    try {
        const res = await fetch(`api/services.php?action=allocations&event_id=${eventId}`);
        const data = await res.json();
        if (data.success) {
            displaySmartResults(data.allocations || []);
        }
    } catch (error) {
        console.error('Load allocations error:', error);
    }
}

async function viewServiceAllocations(eventId, eventTitle) {
    try {
        const res = await fetch(`api/services.php?action=allocations&event_id=${eventId}`);
        const data = await res.json();
        
        if (data.success && data.allocations && data.allocations.length > 0) {
            // Create or update allocations modal
            let modal = document.getElementById('allocations-modal');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'allocations-modal';
                modal.className = 'modal';
                modal.innerHTML = `
                    <div class="modal-content" style="max-width: 800px;">
                        <span class="close" onclick="closeModal('allocations-modal')">&times;</span>
                        <h2 id="allocations-modal-title">Service Allocations</h2>
                        <div id="allocations-content" class="smart-grid" style="margin-top: 20px;"></div>
                    </div>
                `;
                document.body.appendChild(modal);
                
                // Close modal when clicking outside
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) {
                        closeModal('allocations-modal');
                    }
                });
            }
            
            document.getElementById('allocations-modal-title').textContent = `Service Allocations - ${eventTitle}`;
            const container = document.getElementById('allocations-content');
            
            container.innerHTML = data.allocations.map(item => `
                <div class="smart-card">
                    <div class="smart-card-header">
                        <span class="tag">${item.category}</span>
                        <span class="confidence">Confidence ${(item.confidence || 0).toFixed(2)}</span>
                        <span class="badge ${item.status}">${item.status}</span>
                    </div>
                    <h3>${escapeHtml(item.vendor_name || item.name)}</h3>
                    <p class="text-muted">${escapeHtml(item.notes || 'Recommended vendor')}</p>
                    <div class="smart-meta">
                        <div><strong>Rating:</strong> ${(item.rating || 0).toFixed(1)}/5.0</div>
                        <div><strong>Coverage:</strong> ${escapeHtml(item.coverage || 'N/A')}</div>
                        ${item.suggested_budget ? `<div><strong>Suggested Budget:</strong> $${parseFloat(item.suggested_budget).toFixed(2)}</div>` : ''}
                    </div>
                </div>
            `).join('');
            
            modal.style.display = 'block';
        } else {
            alert('No service allocations found for this event. Use the AI Smart Planner to generate allocations.');
        }
    } catch (error) {
        console.error('View allocations error:', error);
        alert('An error occurred while loading service allocations');
    }
}

function displaySmartResults(allocations, budgetSplit = {}) {
    const container = document.getElementById('smart-results');
    if (!allocations || allocations.length === 0) {
        container.innerHTML = '<p class="text-muted">No allocations yet. Generate a plan to see suggestions.</p>';
        return;
    }

    const budgetBadges = Object.keys(budgetSplit).length
        ? `<div class="budget-split">${Object.entries(budgetSplit).map(([k,v]) => `<span class="badge">${k}: ${(v*100).toFixed(0)}%</span>`).join(' ')}</div>`
        : '';

    container.innerHTML = budgetBadges + allocations.map(item => `
        <div class="smart-card">
            <div class="smart-card-header">
                <span class="tag">${item.category}</span>
                <span class="confidence">Confidence ${(item.confidence || 0).toFixed(2)}</span>
            </div>
            <h3>${escapeHtml(item.name || item.vendor_name)}</h3>
            <p class="text-muted">${escapeHtml(item.notes || 'Recommended vendor')}</p>
            <div class="smart-meta">
                <div><strong>Rating:</strong> ${item.rating ?? 'N/A'}</div>
                ${item.suggested_budget ? `<div><strong>Suggested budget:</strong> $${Number(item.suggested_budget).toLocaleString()}</div>` : ''}
                <div><strong>Coverage:</strong> ${escapeHtml(item.coverage || 'n/a')}</div>
            </div>
        </div>
    `).join('');
}

function syncServiceChips(preferences) {
    let prefs = preferences;
    if (!prefs) return;
    if (typeof prefs === 'string') {
        try { prefs = JSON.parse(prefs); } catch (_) { prefs = prefs.split(',').map(p => p.trim()); }
    }
    if (!Array.isArray(prefs)) return;
    document.querySelectorAll('#smart-services input').forEach(cb => {
        cb.checked = prefs.includes(cb.value);
    });
}

// Feedback functions
// Setup feedback form handler (called from main DOMContentLoaded)
function setupFeedbackHandlers() {
    const feedbackForm = document.getElementById('feedback-form');
    if (feedbackForm) {
        feedbackForm.addEventListener('submit', handleFeedbackSubmit);
    }
    
    // Rating star click handler
    document.querySelectorAll('.rating-input input[type="radio"]').forEach(radio => {
        radio.addEventListener('change', function() {
            updateStarDisplay(this.value);
        });
    });
}

function updateStarDisplay(rating) {
    const stars = document.querySelectorAll('.rating-input .star');
    const ratingValue = parseInt(rating);
    // Stars are in reverse order (5 to 1), so we need to reverse the logic
    stars.forEach((star, index) => {
        const starValue = 5 - index; // First star is 5, last is 1
        if (starValue <= ratingValue) {
            star.classList.add('active');
        } else {
            star.classList.remove('active');
        }
    });
}

// Initialize star display when modal opens
async function openFeedbackModal(eventId, eventTitle, hasFeedback = false) {
    const modal = document.getElementById('feedback-modal');
    const form = document.getElementById('feedback-form');
    const title = document.getElementById('feedback-modal-title');
    
    document.getElementById('feedback-event-id').value = eventId;
    document.getElementById('feedback-event-title').value = eventTitle;
    title.textContent = hasFeedback ? 'Update Feedback' : 'Provide Feedback';
    
    let currentRating = 5;
    
    // Load existing feedback if available
    if (hasFeedback) {
        try {
            const response = await fetch(`api/feedback.php?action=get&event_id=${eventId}`);
            const data = await response.json();
            
            if (data.success && data.feedback) {
                currentRating = parseInt(data.feedback.rating);
                document.querySelector(`input[name="rating"][value="${currentRating}"]`).checked = true;
                document.getElementById('feedback-text').value = data.feedback.feedback_text || '';
            }
        } catch (error) {
            console.error('Load feedback error:', error);
        }
    } else {
        form.reset();
        document.querySelector('input[name="rating"][value="5"]').checked = true;
        currentRating = 5;
    }
    
    // Update star display
    updateStarDisplay(currentRating);
    
    modal.style.display = 'block';
}

async function handleFeedbackSubmit(e) {
    e.preventDefault();
    
    const eventId = document.getElementById('feedback-event-id').value;
    const rating = document.querySelector('input[name="rating"]:checked').value;
    const feedbackText = document.getElementById('feedback-text').value.trim();
    
    if (!feedbackText) {
        alert('Please enter your feedback');
        return;
    }
    
    try {
        const formData = new FormData();
        formData.append('action', 'submit');
        formData.append('event_id', eventId);
        formData.append('rating', rating);
        formData.append('feedback_text', feedbackText);
        
        const response = await fetch('api/feedback.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            closeModal('feedback-modal');
            alert('Feedback submitted successfully! Thank you for your feedback.');
            loadRegistrations();
        } else {
            alert(data.message || 'Failed to submit feedback');
        }
    } catch (error) {
        console.error('Feedback submit error:', error);
        alert('An error occurred while submitting feedback');
    }
}

// Utility functions
function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatDateTime(dateString) {
    const date = new Date(dateString);
    return date.toLocaleString();
}

function formatDateTimeLocal(dateString) {
    const date = new Date(dateString);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${year}-${month}-${day}T${hours}:${minutes}`;
}

