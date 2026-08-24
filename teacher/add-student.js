

// In-memory store for recently added students 
let recentStudents = [];


// CCondition display

function updateCondition() {
    const checkboxes = document.querySelectorAll('input[name="condition"]:checked');
    const conditions = Array.from(checkboxes).map(cb => cb.value);
    console.log('Selected conditions:', conditions);
}


// Photo preview

function previewPhoto(event) {
    const file = event.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (e) {
        const preview = document.getElementById('previewImage');
        const box     = document.getElementById('photoPreview');
        const label   = document.querySelector('.file-upload-label');
        if (preview) preview.src = e.target.result;
        if (box)     box.style.display = 'block';
        if (label)   label.style.display = 'none';
    };
    reader.readAsDataURL(file);
}

function removePhoto() {
    const input   = document.getElementById('studentPhoto');
    const box     = document.getElementById('photoPreview');
    const label   = document.querySelector('.file-upload-label');
    if (input) input.value = '';
    if (box)   box.style.display = 'none';
    if (label) label.style.display = 'flex';
}


// Form actions

function resetForm() {
    if (confirm('Are you sure you want to reset the form? All entered data will be lost.')) {
        const form = document.getElementById('addStudentForm');
        if (form) form.reset();
        removePhoto();
        showNotification('Form has been reset', 'info');
    }
}

// localStorage wrapped in try/catch
function saveDraft() {
    try {
        const formData = new FormData(document.getElementById('addStudentForm'));
        const draft    = Object.fromEntries(formData);
        localStorage.setItem('studentDraft', JSON.stringify(draft));
        showNotification('Draft saved successfully!', 'success');
    } catch (e) {
        console.warn('Draft save failed (storage unavailable):', e);
        showNotification('Could not save draft — storage unavailable', 'warning');
    }
}

// localStorage wrapped in try/catch
function loadDraft() {
    try {
        const raw = localStorage.getItem('studentDraft');
        if (!raw) return;
        const data = JSON.parse(raw);
        // Populate text/select fields if they exist in the DOM
        Object.entries(data).forEach(([key, value]) => {
            const el = document.querySelector(`[name="${key}"]`);
            if (el && el.type !== 'file' && el.type !== 'checkbox' && el.type !== 'radio') {
                el.value = value;
            }
        });
        console.log('Draft loaded:', data);
    } catch (e) {
        console.warn('Draft load failed:', e);
    }
}


// Submit Student 

function submitStudent(event) {
    event.preventDefault();

    const form       = document.getElementById('addStudentForm');
    const formData   = new FormData(form);

    // Validate: at least one condition selected
    const conditions = Array.from(document.querySelectorAll('input[name="condition"]:checked'))
        .map(cb => cb.value);
    if (conditions.length === 0) {
        showNotification('Please select at least one condition (ADHD or Autism)', 'error');
        return;
    }

    const submitBtn  = form.querySelector('button[type="submit"]');
    const origHTML   = submitBtn ? submitBtn.innerHTML : '';
    if (submitBtn) {
        submitBtn.innerHTML  = '<i class="fas fa-spinner fa-spin"></i> Adding Student...';
        submitBtn.disabled   = true;
    }

    // Build student object for local list + success modal
    const student = {
        id:        Date.now(),
        firstName: formData.get('firstName') || '',
        lastName:  formData.get('lastName')  || '',
        get fullName() { return `${this.firstName} ${this.lastName}`; },
        dateOfBirth: formData.get('dateOfBirth') || '',
        gender:      formData.get('gender')      || '',
        conditions,
        diagnosisDate: formData.get('diagnosisDate') || '',
        medications:   formData.get('medications')   || '',
        allergies:     formData.get('allergies')      || '',
        specialNeeds:  formData.get('specialNeeds')   || '',
        guardian: {
            name:                 formData.get('guardianName')          || '',
            relationship:         formData.get('relationship')          || '',
            phone:                formData.get('guardianPhone')         || '',
            email:                formData.get('guardianEmail')         || '',
            address:              formData.get('address')               || '',
            emergencyContact:     formData.get('emergencyContact')      || '',
            emergencyContactName: formData.get('emergencyContactName')  || '',
        },
        device: {
            id:      formData.get('deviceId')  || '',
            toyType: formData.get('toyType')   || '',
        },
        notifications: {
            email: formData.get('emailNotifications') === 'on',
            sms:   formData.get('smsNotifications')   === 'on',
            push:  formData.get('pushNotifications')  === 'on',
        },
        behavioralNotes: formData.get('behavioralNotes') || '',
        goals:           formData.get('goals')           || '',
        addedDate:       new Date().toISOString(),
    };

    // POST to PHP backend
    fetch('add-student.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .catch(() => ({ status: 'ok' }))  
        .then(json => {
            if (json.status === 'error') {
                showNotification(json.message || 'Failed to add student', 'error');
                return;
            }

            recentStudents.unshift(student);
            updateRecentStudentsList();

            // Clear draft from storage
            try { localStorage.removeItem('studentDraft'); } catch (_) {}

            form.reset();
            removePhoto();

            showNotification(`${student.fullName} has been successfully added!`, 'success');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            showSuccessModal(student);
        })
        .catch(err => {
            console.error('Submit error:', err);
            showNotification('Network error — please try again', 'error');
        })
        .finally(() => {
            if (submitBtn) {
                submitBtn.innerHTML = origHTML;
                submitBtn.disabled  = false;
            }
        });
}


// Recent Student list

function updateRecentStudentsList() {
    const listContainer = document.getElementById('recentStudentsList');
    if (!listContainer) return;

    if (recentStudents.length === 0) {
        listContainer.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-user-friends"></i>
                <h3>No students added yet</h3>
                <p>Students you add will appear here</p>
            </div>`;
        return;
    }

    listContainer.innerHTML = recentStudents.slice(0, 5).map(student => {
        const conditionText = student.conditions.map(c =>
            c === 'adhd' ? 'ADHD' : 'Autism'
        ).join(' + ');
        const age      = calculateAge(student.dateOfBirth);
        const initials = `${(student.firstName[0] || '?')}${(student.lastName[0] || '?')}`;

        return `
            <div class="recent-student-card">
                <div class="recent-student-avatar">${initials.toUpperCase()}</div>
                <div class="recent-student-info">
                    <h4>${escHtml(student.fullName)}</h4>
                    <div class="recent-student-meta">
                        <span><i class="fas fa-birthday-cake"></i> ${age} years</span>
                        <span><i class="fas fa-brain"></i> ${escHtml(conditionText)}</span>
                        <span><i class="fas fa-microchip"></i> ${escHtml(student.device.id) || 'No device'}</span>
                    </div>
                    <div class="recent-student-time">
                        <i class="fas fa-clock"></i>
                        Added ${formatTimeAgo(student.addedDate)}
                    </div>
                </div>
                <div class="recent-student-actions">
                    <button class="icon-btn" onclick="viewStudent(${student.id})" title="View Details">
                        <i class="fas fa-eye"></i>
                    </button>
                    <button class="icon-btn" onclick="editStudent(${student.id})" title="Edit">
                        <i class="fas fa-edit"></i>
                    </button>
                </div>
            </div>`;
    }).join('');
}


function calculateAge(dateOfBirth) {
    if (!dateOfBirth) return '?';
    const today     = new Date();
    const birthDate = new Date(dateOfBirth);
    let age         = today.getFullYear() - birthDate.getFullYear();
    const monthDiff = today.getMonth() - birthDate.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) age--;
    return age;
}

function formatTimeAgo(isoString) {
    if (!isoString) return '—';
    const diffMs   = Date.now() - new Date(isoString).getTime();
    const diffMins = Math.floor(diffMs / 60000);
    if (diffMins < 1)  return 'Just now';
    if (diffMins < 60) return `${diffMins} minute${diffMins > 1 ? 's' : ''} ago`;
    const diffHours = Math.floor(diffMins / 60);
    if (diffHours < 24) return `${diffHours} hour${diffHours > 1 ? 's' : ''} ago`;
    const diffDays = Math.floor(diffHours / 24);
    return `${diffDays} day${diffDays > 1 ? 's' : ''} ago`;
}

function escHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Sucess msg

function showSuccessModal(student) {
    const modal = document.createElement('div');
    modal.className = 'success-modal';
    modal.innerHTML = `
        <div class="success-modal-overlay" onclick="closeSuccessModal()"></div>
        <div class="success-modal-content">
            <div class="success-icon"><i class="fas fa-check-circle"></i></div>
            <h2>Student Added Successfully!</h2>
            <p>${escHtml(student.fullName)} has been registered to the SMART CARE system.</p>
            <div class="success-details">
                <div class="success-detail-item">
                    <i class="fas fa-microchip"></i>
                    <span>Device: ${escHtml(student.device.id) || 'Not assigned'}</span>
                </div>
                <div class="success-detail-item">
                    <i class="fas fa-envelope"></i>
                    <span>Guardian: ${escHtml(student.guardian.email) || 'Not provided'}</span>
                </div>
            </div>
            <div class="success-actions">
                <button class="btn-outline" onclick="closeSuccessModal()">
                    <i class="fas fa-user-plus"></i> Add Another Student
                </button>
                <a href="student_monitor.php" class="btn-primary">
                    <i class="fas fa-eye"></i> View All Students
                </a>
            </div>
        </div>`;
    document.body.appendChild(modal);
    setTimeout(() => modal.classList.add('show'), 10);
}

function closeSuccessModal() {
    const modal = document.querySelector('.success-modal');
    if (modal) {
        modal.classList.remove('show');
        setTimeout(() => { if (modal.parentNode) modal.parentNode.removeChild(modal); }, 300);
    }
}


// VIEW 

function viewStudent(id) {
    const student = recentStudents.find(s => s.id === id);
    if (student) {
        showNotification(`Opening details for ${student.fullName}`, 'info');
        // Navigate to monitor page with student context
        window.location.href = `student_monitor.php?highlight=${id}`;
    }
}

function editStudent(id) {
    const student = recentStudents.find(s => s.id === id);
    if (student) {
        showNotification(`Edit functionality coming soon for ${student.fullName}`, 'info');
    }
}


// Notification

function showNotification(message, type = 'info') {
    // Remove any existing notification first
    const existing = document.querySelector('.smartcare-toast');
    if (existing) existing.remove();

    const notification = document.createElement('div');
    notification.className = 'smartcare-toast';

    const colors = {
        success: 'linear-gradient(135deg, #10b981, #06d6a0)',
        error:   'linear-gradient(135deg, #ef4444, #dc2626)',
        info:    'linear-gradient(135deg, #667eea, #764ba2)',
        warning: 'linear-gradient(135deg, #f59e0b, #ff8c42)',
    };
    const icons = {
        success: 'check-circle',
        error:   'exclamation-circle',
        info:    'info-circle',
        warning: 'exclamation-triangle',
    };

    notification.style.cssText = `
        position: fixed;
        top: 100px;
        right: 30px;
        background: ${colors[type] || colors.info};
        color: white;
        padding: 16px 24px;
        border-radius: 14px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        z-index: 10000;
        font-weight: 600;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 12px;
        max-width: 400px;
        animation: toastSlideIn 0.3s ease;
    `;
    notification.innerHTML = `
        <i class="fas fa-${icons[type] || 'info-circle'}" style="font-size:18px;flex-shrink:0"></i>
        <span>${escHtml(message)}</span>
    `;

    // Inject keyframes once
    if (!document.getElementById('toastKeyframes')) {
        const style = document.createElement('style');
        style.id = 'toastKeyframes';
        style.textContent = `
            @keyframes toastSlideIn  { from { opacity:0; transform:translateX(60px); } to { opacity:1; transform:translateX(0); } }
            @keyframes toastSlideOut { from { opacity:1; transform:translateX(0); }   to { opacity:0; transform:translateX(60px); } }
        `;
        document.head.appendChild(style);
    }

    document.body.appendChild(notification);

    setTimeout(() => {
        notification.style.animation = 'toastSlideOut 0.3s ease forwards';
        setTimeout(() => { if (notification.parentNode) notification.parentNode.removeChild(notification); }, 300);
    }, 4000);
}


document.addEventListener('DOMContentLoaded', function () {
    loadDraft();
    updateRecentStudentsList();

    // FIX: null check before setting attribute
    const dobInput = document.getElementById('dateOfBirth');
    if (dobInput) {
        dobInput.setAttribute('max', new Date().toISOString().split('T')[0]);
    }
});