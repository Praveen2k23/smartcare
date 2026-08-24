// Assigned activities storage
let assignedActivities = [];

// Show category
function showCategory(category, event) {
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    if (event && event.target) event.target.classList.add('active');
    
    // Hide all sections
    document.getElementById('adhd-activities').style.display = 'none';
    document.getElementById('autism-activities').style.display = 'none';
    document.getElementById('combined-activities').style.display = 'none';
    
    // Show selected section
    document.getElementById(category + '-activities').style.display = 'block';
}

// Assign activity
function assignActivity(activityName) {
    const activity = {
        id: Date.now(),
        name: activityName,
        assignedAt: new Date().toLocaleTimeString('en-US', { 
            hour: '2-digit', 
            minute: '2-digit' 
        }),
        status: 'pending'
    };
    
    assignedActivities.push(activity);
    updateAssignedList();
    
    // Show success notification
    showNotification(`${activityName} has been assigned!`, 'success');
}

// Remove assigned activity
function removeActivity(activityId) {
    assignedActivities = assignedActivities.filter(a => a.id !== activityId);
    updateAssignedList();
    showNotification('Activity removed', 'info');
}

// Update assigned activities list
function updateAssignedList() {
    const assignedList = document.getElementById('assignedActivities');
    
    if (assignedActivities.length === 0) {
        assignedList.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3>No activities assigned yet</h3>
                <p>Select activities from above to assign to students</p>
            </div>
        `;
        return;
    }
    
    assignedList.innerHTML = assignedActivities.map(activity => `
        <div class="assigned-activity-item">
            <div>
                <h4>${activity.name}</h4>
                <p>Assigned at ${activity.assignedAt} • Status: ${activity.status}</p>
            </div>
            <button class="remove-btn" onclick="removeActivity(${activity.id})">
                <i class="fas fa-trash"></i>
                Remove
            </button>
        </div>
    `).join('');
}

// Show notification
function showNotification(message, type) {
    // Create notification element
    const notification = document.createElement('div');
    notification.style.cssText = `
        position: fixed;
        top: 100px;
        right: 30px;
        background: ${type === 'success' ? 'linear-gradient(135deg, #10b981, #06d6a0)' : 'linear-gradient(135deg, #667eea, #764ba2)'};
        color: white;
        padding: 16px 24px;
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        z-index: 10000;
        font-weight: 600;
        font-size: 14px;
        animation: slideIn 0.3s ease;
    `;
    notification.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'}"></i>
        ${message}
    `;
    
    // Add to page
    document.body.appendChild(notification);
    
    // Remove after 3 seconds
    setTimeout(() => {
        notification.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => {
            document.body.removeChild(notification);
        }, 300);
    }, 3000);
}

// Add animations
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from {
            transform: translateX(400px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOut {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(400px);
            opacity: 0;
        }
    }
`;
document.head.appendChild(style);

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    updateAssignedList();
});
