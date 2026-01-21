// Royal Booking – frontend + Stripe integration
// Uses global RTB_CONFIG from wp_localize_script
// Exposes RTB object for step navigation and helpers

(function () {
    if (typeof RTB_CONFIG === 'undefined') {
        console.error('RTB: RTB_CONFIG is not defined.');
        return;
    }

    let stripe = null;
    let cardElement = null;

    const MEALS = Array.isArray(RTB_CONFIG.meals) ? RTB_CONFIG.meals : [];
    const MAX_GUESTS = RTB_CONFIG.maxGuests || 10;

    const DEPOSIT_ADULT = typeof RTB_CONFIG.depositAdult === 'number' ? RTB_CONFIG.depositAdult : 10;
    const DEPOSIT_CHILD = typeof RTB_CONFIG.depositChild === 'number' ? RTB_CONFIG.depositChild : 10;
    const DEPOSIT_INFANT = typeof RTB_CONFIG.depositInfant === 'number' ? RTB_CONFIG.depositInfant : 10;

    const CURRENCY_SYMBOL = RTB_CONFIG.currencySymbol || '£';

    const DATE_OPTIONS_COUNT = 5;

    let currentStep = 1;
    const bookingData = {
        date: '',
        day: '',
        mealType: '',
        timeSlot: '',
        seatingTime: '',
        adults: 1,
        children: 0,
        infants: 0,
        deposit: DEPOSIT_ADULT,
        name: '',
        email: '',
        phone: '',
        requests: ''
    };

    function getTodayISO() {
        const now = new Date();
        return now.toISOString().split('T')[0];
    }

    function isSelectedDateToday() {
        if (!bookingData.date) return false;
        return bookingData.date === getTodayISO();
    }

    function parseTimeToMinutes(timeStr) {
        if (!timeStr || typeof timeStr !== 'string') return null;
        const parts = timeStr.trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
        if (!parts) return null;
        let hour = parseInt(parts[1], 10);
        const minute = parseInt(parts[2], 10);
        const ampm = parts[3].toUpperCase();

        if (ampm === 'PM' && hour !== 12) hour += 12;
        if (ampm === 'AM' && hour === 12) hour = 0;

        return hour * 60 + minute;
    }

    function initStripe() {
        if (typeof Stripe === 'undefined') {
            console.error('RTB: Stripe.js is not loaded.');
            return;
        }
        if (!RTB_CONFIG.stripePublicKey) {
            console.warn('RTB: Stripe publishable key not configured.');
            return;
        }

        stripe = Stripe(RTB_CONFIG.stripePublicKey);
        const elements = stripe.elements();
        cardElement = elements.create('card', {
            hidePostalCode: true
        });

        const container = document.getElementById('rtb-card-element');
        if (!container) {
            console.warn('RTB: #rtb-card-element not found.');
            return;
        }

        cardElement.mount('#rtb-card-element');
    }

    async function rtbAjax(action, payload) {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', RTB_CONFIG.nonce);

        Object.keys(payload || {}).forEach((key) => {
            formData.append(key, payload[key]);
        });

        const response = await fetch(RTB_CONFIG.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        });

        let json;
        try {
            json = await response.json();
        } catch (e) {
            throw new Error('Unexpected server response.');
        }

        if (!json || !json.success) {
            const msg = json && json.data && json.data.message
                ? json.data.message
                : 'Unknown server error.';
            throw new Error(msg);
        }

        return json.data;
    }

    function alertModal(message) {
        const modal = document.getElementById('rtb-modal');
        const msgEl = document.getElementById('rtb-modal-message');
        if (!modal || !msgEl) {
            alert(message);
            return;
        }
        msgEl.textContent = message;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeModal() {
        const modal = document.getElementById('rtb-modal');
        if (modal) {
            modal.classList.remove('flex');
            modal.classList.add('hidden');
        }
    }

    function updateProgressBar() {
        const bar = document.getElementById('rtb-progress-bar');
        const indicator = document.getElementById('rtb-step-indicator');
        const totalSteps = 4;
        if (bar) {
            const percentage = Math.max(1, (currentStep / totalSteps) * 100);
            bar.style.width = `${percentage}%`;
        }
        if (indicator) {
            indicator.textContent = `Step ${currentStep} of ${totalSteps}`;
        }
    }

    function updateStepUI() {
        document.querySelectorAll('.step-content').forEach((section) => {
            const step = parseInt(section.dataset.step, 10);
            if (step === currentStep) {
                section.classList.remove('hidden');
            } else {
                section.classList.add('hidden');
            }
        });

        document.querySelectorAll('.header-tab').forEach((tab) => {
            const step = parseInt(tab.dataset.step, 10);
            tab.classList.remove('current', 'complete');
            if (step < currentStep) {
                tab.classList.add('complete');
            } else if (step === currentStep) {
                tab.classList.add('current');
            }
        });

        if (currentStep === 2) {
            updateStep2Summary();
            updatePeopleCountUI();
        }
        if (currentStep === 3) {
            updateStep3Summary();
        }
        if (currentStep === 4) {
            updatePaymentSummary();
        }

        updateProgressBar();
    }

    function showFieldError(fieldId, message) {
        const field = document.getElementById(fieldId);
        const errorDiv = document.getElementById(`${fieldId}-error`);
        
        if (field) {
            field.classList.add('border-red-500', 'focus:ring-red-500');
            field.classList.remove('border-zinc-200', 'focus:ring-zinc-700', 'focus:border-zinc-700');
        }
        
        if (errorDiv) {
            errorDiv.textContent = message;
            errorDiv.classList.remove('hidden');
        }
    }

    function clearFieldError(fieldId) {
        const field = document.getElementById(fieldId);
        const errorDiv = document.getElementById(`${fieldId}-error`);
        
        if (field) {
            field.classList.remove('border-red-500', 'focus:ring-red-500');
            field.classList.add('border-zinc-200', 'focus:ring-zinc-700', 'focus:border-zinc-700');
        }
        
        if (errorDiv) {
            errorDiv.textContent = '';
            errorDiv.classList.add('hidden');
        }
    }

    function validateUKPhoneNumber(phone) {
        // UK phone number validation
        const ukPhoneRegex = /^(?:(?:\(?(?:0(?:0|11)\)?[\s-]?\(?|\+)44\)?[\s-]?(?:\(?0\)?[\s-]?)?)|(?:\(?0))(?:(?:\d{5}\)?[\s-]?\d{4,5})|(?:\d{4}\)?[\s-]?(?:\d{5}|\d{3}[\s-]?\d{3}))|(?:\d{3}\)?[\s-]?\d{3}[\s-]?\d{3,4})|(?:\d{2}\)?[\s-]?\d{4}[\s-]?\d{4}))(?:[\s-]?(?:x|ext\.?|\#)\d{3,4})?$/;
        return ukPhoneRegex.test(phone.replace(/\s+/g, ''));
    }

    function validateStep(step) {
        let isValid = true;
        
        if (step === 1) {
            // Clear previous errors
            clearFieldError('date');
            clearFieldError('meal-type');
            clearFieldError('time-slot');
            clearFieldError('seating-time');
            
            if (!bookingData.date) {
                showFieldError('date', 'Please select a reservation date.');
                isValid = false;
            }
            if (!bookingData.mealType) {
                showFieldError('meal-type', 'Please select a meal type.');
                isValid = false;
            }
            if (!bookingData.timeSlot || !bookingData.seatingTime) {
                if (!bookingData.timeSlot) {
                    showFieldError('time-slot', 'Please select a time slot.');
                }
                if (!bookingData.seatingTime) {
                    showFieldError('seating-time', 'Please select a seating time.');
                }
                isValid = false;
            }
            return isValid;
        }
        
        if (step === 2) {
            // Clear previous errors
            clearFieldError('adults');
            clearFieldError('total-guests');
            
            if (bookingData.adults < 1) {
                showFieldError('adults', 'A minimum of 1 adult is required.');
                isValid = false;
            }
            
            const total = bookingData.adults + bookingData.children + bookingData.infants;
            if (total > MAX_GUESTS) {
                showFieldError('total-guests', `Maximum ${MAX_GUESTS} guests allowed.`);
                isValid = false;
            }
            
            return isValid;
        }
        
        if (step === 3) {
            const name = document.getElementById('full-name').value.trim();
            const email = document.getElementById('email').value.trim();
            const phone = document.getElementById('phone').value.trim();
            
            // Clear previous errors
            clearFieldError('full-name');
            clearFieldError('email');
            clearFieldError('phone');
            
            // Name validation
            if (!name) {
                showFieldError('full-name', 'Please enter your full name.');
                isValid = false;
            } else if (name.length < 2) {
                showFieldError('full-name', 'Name must be at least 2 characters.');
                isValid = false;
            }
            
            // Email validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!email) {
                showFieldError('email', 'Please enter your email address.');
                isValid = false;
            } else if (!emailRegex.test(email)) {
                showFieldError('email', 'Please enter a valid email address.');
                isValid = false;
            }
            
            // Phone validation (UK numbers only)
            if (!phone) {
                showFieldError('phone', 'Please enter your phone number.');
                isValid = false;
            } else if (!validateUKPhoneNumber(phone)) {
                showFieldError('phone', 'Please enter a valid UK phone number.');
                isValid = false;
            }
            
            return isValid;
        }
        
        return true;
    }

    function collectData(step) {
        if (step === 3) {
            bookingData.name = document.getElementById('full-name').value.trim();
            bookingData.email = document.getElementById('email').value.trim();
            bookingData.phone = document.getElementById('phone').value.trim();
            bookingData.requests = document.getElementById('requests').value.trim();
        }
    }

    function nextStep() {
        if (!validateStep(currentStep)) {
            return;
        }
        collectData(currentStep);
        if (currentStep < 4) {
            currentStep += 1;
            updateStepUI();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function prevStep() {
        if (currentStep > 1) {
            currentStep -= 1;
            updateStepUI();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function generateDateButtons() {
        const container = document.getElementById('date-selection-container');
        const dateInput = document.getElementById('future-date-select');
        if (!container || !dateInput) return;

        container.innerHTML = '';

        const today = new Date();
        const todayISO = today.toISOString().split('T')[0];
        dateInput.min = todayISO;

        const formatDate = (date) => date.toLocaleDateString('en-GB', {
            day: 'numeric',
            month: 'long'
        });
        const formatDay = (date, isToday) => {
            if (isToday) return 'Today';
            return date.toLocaleDateString('en-GB', { weekday: 'long' });
        };

        for (let i = 0; i < DATE_OPTIONS_COUNT; i += 1) {
            const date = new Date(today);
            date.setDate(today.getDate() + i);
            const isToday = i === 0;
            const dateString = date.toISOString().split('T')[0];

            const button = document.createElement('button');
            button.type = 'button';
            button.className = `date-option rtb-card-button w-full rounded-xl border border-zinc-200 bg-white/80 p-3 text-left ${i === 0 ? 'ring-2 ring-zinc-800 border-zinc-800' : ''}`;
            button.dataset.date = dateString;
            button.dataset.day = formatDay(date, isToday);
            button.innerHTML = `
                <span class="text-[11px] uppercase tracking-wide ${isToday ? 'text-zinc-800 font-semibold' : 'text-zinc-400'}">${formatDay(date, isToday)}</span>
                <span class="block text-sm font-semibold text-zinc-900">${formatDate(date)}</span>
            `;

            button.addEventListener('click', () => {
                document.querySelectorAll('.date-option').forEach((b) => {
                    b.classList.remove('ring-2', 'ring-zinc-800', 'border-zinc-800');
                });
                button.classList.add('ring-2', 'ring-zinc-800', 'border-zinc-800');
                dateInput.value = '';
                bookingData.date = dateString;
                bookingData.day = button.dataset.day;
                clearFieldError('date');
                refreshTimeAndSeatingForSelectedMeal();
            });

            container.appendChild(button);

            if (i === 0) {
                bookingData.date = dateString;
                bookingData.day = button.dataset.day;
            }
        }

        dateInput.addEventListener('change', (e) => {
            const selectedDate = e.target.value;
            if (!selectedDate) return;
            if (selectedDate < dateInput.min) {
                showFieldError('date', 'You cannot select a date before today.');
                e.target.value = '';
                return;
            }

            document.querySelectorAll('.date-option').forEach((b) => {
                b.classList.remove('ring-2', 'ring-zinc-800', 'border-zinc-800');
            });
            bookingData.date = selectedDate;
            bookingData.day = new Date(selectedDate).toLocaleDateString('en-GB', { weekday: 'long' });
            clearFieldError('date');
            refreshTimeAndSeatingForSelectedMeal();
        });

        // Add error div for date
        if (!document.getElementById('date-error')) {
            const errorDiv = document.createElement('div');
            errorDiv.id = 'date-error';
            errorDiv.className = 'mt-1 text-xs text-red-600 hidden';
            container.parentNode.insertBefore(errorDiv, container.nextSibling);
        }
    }

    function buildMealOptions() {
        const container = document.getElementById('meal-type-container');
        if (!container) return;
        container.innerHTML = '';

        if (!MEALS.length) {
            container.innerHTML = '<div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">No meal configuration found. Please configure meals in the admin settings.</div>';
            return;
        }

        MEALS.forEach((meal, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `meal-option rtb-card-button w-full rounded-xl border border-zinc-200 bg-white/80 p-3 text-left ${index === 0 ? 'ring-2 ring-zinc-800 border-zinc-800' : ''}`;
            button.dataset.mealId = meal.id;
            button.dataset.mealLabel = meal.label;
            button.innerHTML = `
                <span class="text-[11px] uppercase tracking-wide text-zinc-400 block mb-1">Service</span>
                <span class="text-sm font-semibold text-zinc-900">${meal.label}</span>
            `;

            button.addEventListener('click', () => {
                document.querySelectorAll('.meal-option').forEach((b) => b.classList.remove('ring-2', 'ring-zinc-800', 'border-zinc-800'));
                button.classList.add('ring-2', 'ring-zinc-800', 'border-zinc-800');
                bookingData.mealType = meal.label;
                bookingData.timeSlot = '';
                bookingData.seatingTime = '';
                clearFieldError('meal-type');
                updateTimeSlotUI(meal);
            });

            container.appendChild(button);

            if (index === 0) {
                bookingData.mealType = meal.label;
            }
        });

        if (MEALS[0]) {
            updateTimeSlotUI(MEALS[0]);
        }

        // Add error div for meal type
        if (!document.getElementById('meal-type-error')) {
            const errorDiv = document.createElement('div');
            errorDiv.id = 'meal-type-error';
            errorDiv.className = 'mt-1 text-xs text-red-600 hidden';
            container.parentNode.insertBefore(errorDiv, container.nextSibling);
        }
    }

    function refreshTimeAndSeatingForSelectedMeal() {
        const selectedMealLabel = bookingData.mealType;
        const meal = MEALS.find((m) => m.label === selectedMealLabel) || MEALS[0];
        if (meal) {
            updateTimeSlotUI(meal);
        }
    }

    function updateTimeSlotUI(meal) {
        const container = document.getElementById('time-slots-container');
        if (!container) return;
        container.innerHTML = '';

        if (!meal || !Array.isArray(meal.slots) || !meal.slots.length) {
            container.innerHTML = '<div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">No slots configured for this meal type.</div>';
            return;
        }

        const now = new Date();
        const currentMinutes = now.getHours() * 60 + now.getMinutes();
        const dateIsToday = isSelectedDateToday();

        let firstSelectableSlot = null;

        meal.slots.forEach((slot) => {
            let seatingOptions = Array.isArray(slot.seating) ? slot.seating.slice() : [];

            if (dateIsToday) {
                const futureSeating = seatingOptions.filter((timeStr) => {
                    const minutes = parseTimeToMinutes(timeStr);
                    if (minutes === null) return false;
                    return minutes > currentMinutes;
                });
                seatingOptions = futureSeating;
            }

            if (!seatingOptions.length) {
                return;
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'time-slot-option rtb-card-button w-full rounded-xl border border-zinc-200 bg-white/80 p-3 text-left';
            button.dataset.slot = slot.label;
            button.dataset.seatingOptions = JSON.stringify(seatingOptions);
            button.innerHTML = `
                <span class="text-[11px] uppercase tracking-wide text-zinc-500 block mb-1">Available Slot</span>
                <span class="text-sm text-zinc-900">${slot.label}</span>
            `;
            button.addEventListener('click', () => {
                document.querySelectorAll('.time-slot-option').forEach((b) => b.classList.remove('ring-2', 'ring-zinc-800', 'border-zinc-800'));
                button.classList.add('ring-2', 'ring-zinc-800', 'border-zinc-800');
                bookingData.timeSlot = slot.label;
                clearFieldError('time-slot');

                const seating = JSON.parse(button.dataset.seatingOptions || '[]');
                bookingData.seatingTime = '';
                updateSeatingTimeUI(seating);
            });
            container.appendChild(button);

            if (!firstSelectableSlot) {
                firstSelectableSlot = { slot, seatingOptions, button };
            }
        });

        const seatingContainer = document.getElementById('seating-time-container');

        if (!firstSelectableSlot) {
            container.innerHTML = '<div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">No remaining time slots are available for this date. Please choose another date.</div>';
            if (seatingContainer) {
                seatingContainer.innerHTML = '<div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">All seating times for today have passed. Please choose a later date.</div>';
            }
            bookingData.timeSlot = '';
            bookingData.seatingTime = '';
            return;
        }

        firstSelectableSlot.button.classList.add('ring-2', 'ring-zinc-800', 'border-zinc-800');
        bookingData.timeSlot = firstSelectableSlot.slot.label;
        updateSeatingTimeUI(firstSelectableSlot.seatingOptions);

        // Add error div for time slot
        if (!document.getElementById('time-slot-error')) {
            const errorDiv = document.createElement('div');
            errorDiv.id = 'time-slot-error';
            errorDiv.className = 'mt-1 text-xs text-red-600 hidden';
            container.parentNode.insertBefore(errorDiv, container.nextSibling);
        }
    }

    function updateSeatingTimeUI(seatingOptions) {
        const container = document.getElementById('seating-time-container');
        if (!container) return;
        container.innerHTML = '';

        if (!seatingOptions || !seatingOptions.length) {
            container.innerHTML = '<div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">Please select a time slot first.</div>';
            bookingData.seatingTime = '';
            return;
        }

        seatingOptions.forEach((time, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `seating-time-option rtb-card-button w-full rounded-xl border border-zinc-200 bg-white/80 p-3 text-left ${index === 0 ? 'ring-2 ring-zinc-800 border-zinc-800' : ''}`;
            button.dataset.time = time;
            button.innerHTML = `
                <span class="text-[11px] uppercase tracking-wide text-zinc-500 block mb-1">Seating</span>
                <span class="block text-sm font-semibold text-zinc-900">${time}</span>
            `;
            button.addEventListener('click', () => {
                document.querySelectorAll('.seating-time-option').forEach((b) => b.classList.remove('ring-2', 'ring-zinc-800', 'border-zinc-800'));
                button.classList.add('ring-2', 'ring-zinc-800', 'border-zinc-800');
                bookingData.seatingTime = time;
                clearFieldError('seating-time');
            });

            container.appendChild(button);

            if (index === 0) {
                bookingData.seatingTime = time;
            }
        });

        // Add error div for seating time
        if (!document.getElementById('seating-time-error')) {
            const errorDiv = document.createElement('div');
            errorDiv.id = 'seating-time-error';
            errorDiv.className = 'mt-1 text-xs text-red-600 hidden';
            container.parentNode.insertBefore(errorDiv, container.nextSibling);
        }
    }

    function handleCountChange(type, change) {
        const minCount = type === 'adults' ? 1 : 0;
        const newCount = bookingData[type] + change;
        const currentTotal = bookingData.adults + bookingData.children + bookingData.infants;

        if (change > 0 && currentTotal >= MAX_GUESTS) {
            showFieldError('total-guests', `Maximum table size is ${MAX_GUESTS} guests.`);
            return;
        }

        if (newCount >= minCount) {
            bookingData[type] = newCount;
            updatePeopleCountUI();
            clearFieldError('adults');
            clearFieldError('total-guests');
        }
    }

    function updatePeopleCountUI() {
        const adults = bookingData.adults;
        const children = bookingData.children;
        const infants = bookingData.infants;

        const adultsDisplay = document.getElementById('adults-display');
        const adultCountSelected = document.getElementById('adult-count-selected');
        const childrenDisplay = document.getElementById('children-display');
        const childrenCountSelected = document.getElementById('children-count-selected');
        const infantsDisplay = document.getElementById('infants-display');
        const infantsCountSelected = document.getElementById('infants-count-selected');

        if (!adultsDisplay) return;

        adultsDisplay.textContent = `${adults} Adult${adults !== 1 ? 's' : ''}`;
        if (adultCountSelected) adultCountSelected.textContent = `${adults} Adult${adults !== 1 ? 's' : ''} Selected`;
        childrenDisplay.textContent = `${children} Child${children !== 1 ? 'ren' : ''}`;
        if (childrenCountSelected) childrenCountSelected.textContent = `${children} Child${children !== 1 ? 'ren' : ''} Selected`;
        infantsDisplay.textContent = `${infants} Infant${infants !== 1 ? 's' : ''}`;
        if (infantsCountSelected) infantsCountSelected.textContent = `${infants} Infant${infants !== 1 ? 's' : ''} Selected`;

        document.getElementById('adults-minus').disabled = adults <= 1;
        document.getElementById('children-minus').disabled = children <= 0;
        document.getElementById('infants-minus').disabled = infants <= 0;

        const totalPeople = adults + children + infants;

        const depositAdultTotal = adults * DEPOSIT_ADULT;
        const depositChildTotal = children * DEPOSIT_CHILD;
        const depositInfantTotal = infants * DEPOSIT_INFANT;

        bookingData.deposit = depositAdultTotal + depositChildTotal + depositInfantTotal;

        document.getElementById('total-people-display').textContent = `${totalPeople} Person${totalPeople !== 1 ? 's' : ''}`;

        let includesText = `Includes ${adults} Adult${adults !== 1 ? 's' : ''}`;
        if (children > 0) includesText += `, ${children} Child${children !== 1 ? 'ren' : ''}`;
        if (infants > 0) includesText += `, ${infants} Infant${infants !== 1 ? 's' : ''}`;
        document.getElementById('total-includes-display').textContent = includesText;

        document.getElementById('deposit-display').textContent = `${CURRENCY_SYMBOL}${bookingData.deposit.toFixed(2)}`;
        document.getElementById('deposit-includes-display').textContent = `Deposit calculated per guest type.`;

        const nextButton = document.getElementById('next-step-2');
        if (adults >= 1) {
            nextButton.classList.remove('opacity-60', 'cursor-not-allowed');
        } else {
            nextButton.classList.add('opacity-60', 'cursor-not-allowed');
        }
    }

    function getFormattedDate(dateString) {
        if (!dateString) return 'N/A';
        return new Date(dateString).toLocaleDateString('en-GB', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    }

    function getGuestBreakdown() {
        const adults = bookingData.adults;
        const children = bookingData.children;
        const infants = bookingData.infants;
        const totalPeople = adults + children + infants;
        let breakdown = '';
        if (adults > 0) breakdown += `${adults} Adult${adults !== 1 ? 's' : ''}`;
        if (children > 0) breakdown += `${breakdown ? ', ' : ''}${children} Child${children !== 1 ? 'ren' : ''}`;
        if (infants > 0) breakdown += `${breakdown ? ', ' : ''}${infants} Infant${infants !== 1 ? 's' : ''}`;
        const text = `Deposit: ${adults}x ${CURRENCY_SYMBOL}${DEPOSIT_ADULT.toFixed(2)} + ${children}x ${CURRENCY_SYMBOL}${DEPOSIT_CHILD.toFixed(2)} + ${infants}x ${CURRENCY_SYMBOL}${DEPOSIT_INFANT.toFixed(2)}.`;
        return { totalPeople, breakdown, text };
    }

    function updateStep2Summary() {
        const formattedDate = getFormattedDate(bookingData.date);
        const elMeal = document.getElementById('summary-meal-type');
        const elTime = document.getElementById('summary-seating-time');
        const elDate = document.getElementById('summary-reservation-date');
        if (elMeal) elMeal.textContent = bookingData.mealType || 'N/A';
        if (elTime) elTime.textContent = bookingData.seatingTime || 'N/A';
        if (elDate) elDate.textContent = formattedDate;
    }

    function updateStep3Summary() {
        const formattedDate = getFormattedDate(bookingData.date);
        const { totalPeople, breakdown } = getGuestBreakdown();

        const elMeal = document.getElementById('details-summary-meal-type');
        const elDateTime = document.getElementById('details-summary-date-time');
        const elPeople = document.getElementById('details-summary-people');
        const elDep = document.getElementById('details-summary-deposit');

        if (elMeal) elMeal.textContent = bookingData.mealType || 'Not Selected';
        if (elDateTime) elDateTime.textContent = `${formattedDate} @ ${bookingData.seatingTime || 'N/A'}`;
        if (elPeople) elPeople.textContent = `${totalPeople} guests (${breakdown || 'N/A'})`;
        if (elDep) elDep.textContent = `${CURRENCY_SYMBOL}${bookingData.deposit.toFixed(2)}`;
    }

    function updatePaymentSummary() {
        const formattedDate = getFormattedDate(bookingData.date);
        const { totalPeople, breakdown, text } = getGuestBreakdown();

        const mType = document.getElementById('payment-summary-meal-type');
        const mDate = document.getElementById('payment-summary-date');
        const totalEl = document.getElementById('payment-summary-people-total');
        const breakdownEl = document.getElementById('payment-summary-people-breakdown');
        const depEl = document.getElementById('payment-summary-deposit');
        const depTxt = document.getElementById('payment-summary-deposit-text');

        if (mType) mType.textContent = bookingData.mealType || 'N/A';
        if (mDate) mDate.textContent = `Booking for ${formattedDate} @ ${bookingData.seatingTime || 'N/A'}`;
        if (totalEl) totalEl.textContent = `${totalPeople} People`;
        if (breakdownEl) breakdownEl.textContent = breakdown || 'N/A';
        if (depEl) depEl.textContent = `${CURRENCY_SYMBOL}${bookingData.deposit.toFixed(2)}`;
        if (depTxt) depTxt.textContent = text;

        const n = document.getElementById('payment-summary-name');
        const p = document.getElementById('payment-summary-phone');
        const e = document.getElementById('payment-summary-email');

        if (n) n.textContent = bookingData.name || 'N/A';
        if (p) p.textContent = bookingData.phone || 'N/A';
        if (e) e.textContent = bookingData.email || 'N/A';

        const btn = document.getElementById('confirm-booking-btn');
        if (btn) {
            btn.innerHTML = '';
            btn.insertAdjacentHTML('beforeend', `<span>Confirm &amp; Pay ${CURRENCY_SYMBOL}${bookingData.deposit.toFixed(2)}</span>`);
        }
    }

    async function handleConfirmBooking() {
        if (!stripe || !cardElement) {
            alertModal('Payment system is not ready. Please refresh the page.');
            return;
        }

        const termsAgreed = document.getElementById('terms-agreed').checked;
        if (!termsAgreed) {
            alertModal('Please agree to the reservation and deposit terms to continue.');
            return;
        }

        if (!validateStep(3)) {
            currentStep = 3;
            updateStepUI();
            return;
        }

        collectData(3);
        updatePaymentSummary();

        const btn = document.getElementById('confirm-booking-btn');
        if (!btn) return;
        const originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `
            <svg class="animate-spin h-4 w-4 mr-2 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            Processing...
        `;

        try {
            const totalGuests = bookingData.adults + bookingData.children + bookingData.infants;
            const finalBookingData = {
                ...bookingData,
                totalGuests,
                depositAmount: bookingData.deposit,
                mealType: bookingData.mealType,
                timeSlot: bookingData.timeSlot
            };

            const piData = await rtbAjax('rtb_create_payment_intent', {
                booking: JSON.stringify(finalBookingData)
            });

            const clientSecret = piData.clientSecret;
            const paymentIntentId = piData.paymentIntentId;

            const confirmResult = await stripe.confirmCardPayment(clientSecret, {
                payment_method: {
                    card: cardElement,
                    billing_details: {
                        name: bookingData.name || '',
                        email: bookingData.email || '',
                        phone: bookingData.phone || ''
                    }
                }
            });

            if (confirmResult.error) {
                throw new Error(confirmResult.error.message || 'Payment failed.');
            }

            const paymentIntent = confirmResult.paymentIntent;
            if (!paymentIntent || paymentIntent.status !== 'succeeded') {
                throw new Error('Payment not completed.');
            }

            const saved = await rtbAjax('rtb_save_booking', {
                booking: JSON.stringify(finalBookingData),
                payment_intent_id: paymentIntentId
            });

            const confirmation = document.getElementById('confirmation-details');
            if (confirmation) {
                confirmation.innerHTML = `
                    <p class="mb-2 font-bold text-sm">Booking Details</p>
                    <p class="text-sm">Meal: <span class="font-medium">${bookingData.mealType}</span></p>
                    <p class="text-sm">Date/Time: <span class="font-medium">${getFormattedDate(bookingData.date)} at ${bookingData.seatingTime}</span></p>
                    <p class="text-sm">Total Guests: <span class="font-medium">${finalBookingData.totalGuests}</span></p>
                    <p class="text-sm">Deposit Paid: <span class="font-semibold">${CURRENCY_SYMBOL}${finalBookingData.depositAmount.toFixed(2)}</span></p>
                    <p class="text-sm">Reference ID: <span class="font-mono text-xs">${saved.reference}</span></p>
                `;
            }

            currentStep = 5;
            updateStepUI();
        } catch (err) {
            console.error(err);
            alertModal(err.message || 'Booking failed. Please try again.');
            btn.innerHTML = originalHTML;
            btn.disabled = false;
        }
    }

    function init() {
        initStripe();
        generateDateButtons();
        buildMealOptions();
        updatePeopleCountUI();
        updateStepUI();

        const next1 = document.getElementById('next-step-1');
        if (next1) {
            next1.addEventListener('click', () => {
                if (validateStep(1)) {
                    currentStep = 2;
                    updateStepUI();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
        }

        const confirmBtn = document.getElementById('confirm-booking-btn');
        if (confirmBtn) {
            confirmBtn.addEventListener('click', handleConfirmBooking);
        }

        document.querySelectorAll('button[data-age-chip]').forEach((chip) => {
            chip.addEventListener('click', () => {
                const type = chip.getAttribute('data-age-chip');
                if (type === 'children') {
                    handleCountChange('children', 1);
                } else if (type === 'infants') {
                    handleCountChange('infants', 1);
                }
            });
        });

        const adultLabel = document.getElementById('deposit-adult-label');
        const childLabel = document.getElementById('deposit-child-label');
        const infantLabel = document.getElementById('deposit-infant-label');
        if (adultLabel) adultLabel.textContent = `${CURRENCY_SYMBOL}${DEPOSIT_ADULT.toFixed(2)} deposit per adult`;
        if (childLabel) childLabel.textContent = `${CURRENCY_SYMBOL}${DEPOSIT_CHILD.toFixed(2)} deposit per child`;
        if (infantLabel) infantLabel.textContent = `${CURRENCY_SYMBOL}${DEPOSIT_INFANT.toFixed(2)} deposit per infant`;

        // Add real-time validation for step 3 fields
        document.getElementById('full-name')?.addEventListener('input', function() {
            if (this.value.trim().length >= 2) {
                clearFieldError('full-name');
            }
        });

        document.getElementById('email')?.addEventListener('input', function() {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (emailRegex.test(this.value.trim())) {
                clearFieldError('email');
            }
        });

        document.getElementById('phone')?.addEventListener('input', function() {
            if (validateUKPhoneNumber(this.value.trim())) {
                clearFieldError('phone');
            }
        });

        updateProgressBar();
    }

    document.addEventListener('DOMContentLoaded', init);

    window.RTB = {
        nextStep,
        prevStep,
        handleCountChange,
        closeModal
    };
})();