<template>
    <div class="ticket-scanner-container">
        <!-- Scan Mode Toggle Section -->
        <div class="scan-mode-section">
            <div class="mode-toggle-container">
                <div class="mode-toggle-header">
                    <h5 class="mode-title m-0">
                        <i class="fas fa-cog me-2"></i>{{ trans('em.scan_mode') }}
                    </h5>
                    <p class="mode-subtitle m-0">{{ trans('em.choose_scanning_preference') }}</p>
                </div>
                
                <div class="mode-toggle-buttons">
                    <div class="btn-group mode-btn-group" role="group" aria-label="Scan mode toggle" id="scan-mode-toggle">
                        <input type="radio" class="btn-check" name="scan_all" id="scan_single" autocomplete="off" :value="1" v-model="scanSingle">
                        <label class="btn btn-outline-primary mode-btn" for="scan_single" id="label_single">
                            <div class="mode-btn-content">
                                <i class="fas fa-qrcode mode-icon"></i>
                                <div class="mode-text">
                                    <span class="mode-label">{{ trans('em.check_in_one') }}</span>
                                    <span class="mode-description">{{ trans('em.individual_ticket_scan') }}</span>
                                </div>
                            </div>
                        </label>

                        <input type="radio" class="btn-check" name="scan_all" id="scan_all" autocomplete="off" :value="0" v-model="scanSingle">
                        <label class="btn btn-outline-primary mode-btn" for="scan_all" id="label_all">
                            <div class="mode-btn-content">
                                <i class="fas fa-users mode-icon"></i>
                                <div class="mode-text">
                                    <span class="mode-label">{{ trans('em.check_in_all') }}</span>
                                    <span class="mode-description">{{ trans('em.bulk_check_in') }}</span>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>
                
                <div class="mode-help-text">
                    <div class="help-indicator" :class="{ 'active': scanSingle == 1 }">
                        <i class="fas fa-info-circle me-2"></i>
                        <span v-show="scanSingle == 1" id="help_single">{{ trans('em.scan_each_ticket_individually') }}</span>
                        <span v-show="scanSingle == 0" id="help_all">{{ trans('em.scan_one_ticket_checkin_all') }}</span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Scanner Result Overlay -->
        <div v-if="showResult || (is_manual && showManualDetails)" 
             class="scanner-overlay"
             :class="['scanner-overlay--' + resultType, { 'scanner-overlay--manual': is_manual && showManualDetails }]">
            
            <div class="overlay-content">
                <!-- Manual Mode Details -->
                <template v-if="is_manual && showManualDetails">
                    <div class="result-header manual-header">
                        <div class="header-icon">
                            <i class="fas fa-ticket"></i>
                        </div>
                        <div class="header-content">
                            <h4 class="event-title">{{ manualData.event_title }}</h4>
                            <p class="order-number">{{ trans('em.order_number') }} #{{ manualData.order_number }}</p>
                        </div>
                    </div>
                    
                    <div class="tickets-section">
                        <div v-for="ticket in manualData.tickets" :key="ticket.ticket_id" class="ticket-card">
                            <div class="ticket-header">
                                <i class="fas fa-ticket ticket-icon"></i>
                                <span class="ticket-title">{{ ticket.ticket_title }} <i class="fas fa-xmark"></i> {{ ticket.attendees && ticket.attendees.length > 0 ? ticket.attendees.length : 1 }}</span>
                            </div>
                            
                            <div class="attendees-list">
                                <div v-for="(attendee, idx) in ticket.attendees" :key="idx" class="attendee-item">
                                    <div class="attendee-info">
                                        <div class="attendee-name">{{ attendee.name }}</div>
                                        <div class="attendee-details">
                                            <span v-if="attendee.seat_name" class="seat-info">
                                                <i class="fas fa-chair"></i>{{ attendee.seat_name }}
                                            </span>
                                            <span v-if="isAttendeeCheckedIn(attendee)" class="checkin-time">
                                                <i class="fas fa-clock"></i>{{ attendee.checkin_date }} {{ attendee.checkin_time }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="customer-section">
                        <div class="customer-card">
                            <div class="customer-header">
                                <i class="fas fa-user-circle"></i>
                                <span>{{ trans('em.ticket_buyer') }}</span>
                            </div>
                            <div class="customer-info">
                                <div v-if="manualData.is_bulk == 1 && manualData.distributor_tag" class="customer-distributor">
                                    {{ manualData.distributor_tag }}
                                </div>
                                <div v-else-if="manualData.is_bulk != 1">
                                    <div class="customer-name">{{ manualData.customer_name }}</div>
                                    <div class="customer-email">{{ manualData.customer_email }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="action-section">
                        <div v-if="!areAllAttendeesCheckedIn" class="checkin-action">
                            <button class="btn btn-success btn-lg checkin-btn" :disabled="processing" @click="verifyAndCheckinManual">
                                <i class="fas fa-check-circle me-2"></i>
                                <span v-if="!processing">{{ trans('em.verify_check_in') }}{{ getRemainingAttendeesCount > 0 ? ' (' + getRemainingAttendeesCount + ' ' + trans('em.remaining') + ')' : '' }}</span>
                                <span v-else>{{ trans('em.processing') }}</span>
                            </button>
                        </div>
                        <div v-else class="already-checked-in">
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                {{ trans('em.all_tickets_checked_in') }}
                            </div>
                        </div>
                        
                        <div v-if="manualError" class="error-message">
                            <i class="fas fa-exclamation-circle me-2"></i>{{ manualError }}
                        </div>
                    </div>
                    
                    <div class="overlay-actions">
                        <button class="btn btn-outline-secondary" @click="refreshPage">
                            <i class="fas fa-sync-alt me-2"></i>{{ trans('em.scan_another_ticket') }}
                        </button>
                    </div>
                </template>
                
                <!-- Scan Results -->
                <template v-else-if="showResult">
                    <template v-if="resultType === 'success' || resultType === 'warning'">
                        <div class="result-header" :class="'result-header--' + resultType">
                            <div class="header-icon">
                                <i class="fas fa-check-circle" v-if="resultType === 'success'"></i> 
                                <i class="fas fa-exclamation-triangle" v-if="resultType === 'warning'"></i> 
                            </div>
                            <div class="header-content">
                                <h4 class="event-title is-relative">
                                    {{ resultType === 'success' ? trans('em.check_in_successful') : trans('em.already_checked_in') }}
                                    <span class="total-count"> <i class="fas fa-xmark"></i> {{ getTotalAttendees }}</span>
                                </h4>
                                <p class="result-status">{{ resultData.event_title }}</p>
                                <div class="ticket-counts">
                                    <span v-for="ticket in resultData.tickets" :key="ticket.ticket_id" class="ticket-type-count">
                                        {{ ticket.ticket_title }} <i class="fas fa-xmark"></i> {{ ticket.attendees && ticket.attendees.length > 0 ? ticket.attendees.length : 1 }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="tickets-section">
                            <div v-for="ticket in resultData.tickets" :key="ticket.ticket_id" class="ticket-card">
                                <div class="ticket-header">
                                    <i class="fas fa-ticket ticket-icon"></i>
                                    <span class="ticket-title">{{ ticket.ticket_title }} <i class="fas fa-xmark"></i> {{ ticket.attendees && ticket.attendees.length > 0 ? ticket.attendees.length : 1 }}</span>
                                </div>
                                
                                <div class="attendees-list">
                                    <div v-for="(attendee, idx) in ticket.attendees" :key="idx" class="attendee-item">
                                        <div class="attendee-info">
                                            <div class="attendee-name">{{ attendee.name }}</div>
                                            <div class="attendee-details">
                                                <span v-if="attendee.seat_name" class="seat-info">
                                                    <i class="fas fa-chair"></i>{{ attendee.seat_name }}
                                                </span>
                                                <span class="checkin-time">
                                                    <i class="fas fa-clock"></i>{{ attendee.checkin_date }} {{ attendee.checkin_time }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="customer-section">
                            <div class="customer-card">
                                <div class="customer-header">
                                    <i class="fas fa-user-circle"></i>
                                    <span>{{ trans('em.ticket_buyer') }}</span>
                                </div>
                                <div class="customer-info">
                                    <div v-if="resultData.is_bulk == 1 && resultData.distributor_tag" class="customer-distributor">
                                        {{ resultData.distributor_tag }}
                                    </div>
                                    <div v-else-if="resultData.is_bulk != 1">
                                        <div class="customer-name">{{ resultData.customer_name }}</div>
                                        <div class="customer-email">{{ resultData.customer_email }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div v-if="resultType === 'warning' && is_manual" class="overlay-actions">
                            <button class="btn btn-outline-secondary" @click="refreshPage">
                                <i class="fas fa-sync-alt me-2"></i>{{ trans('em.scan_another_ticket') }}
                            </button>
                        </div>
                    </template>
                    
                    <template v-else>
                        <div class="error-result">
                            <div class="error-icon">
                                <i class="fas fa-ban"></i>
                            </div>
                            <div class="error-content">
                                <h4 class="error-title">{{ trans('em.scan_failed') }}</h4>
                                <p class="error-message">{{ resultMessage }}</p>
                            </div>
                        </div>
                    </template>
                </template>
            </div>
        </div>

        <!-- Scanner Interface -->
        <div class="scanner-interface" v-else>
            <div class="scanner-container">
                <!-- Camera Scanner -->
                <div v-if="!is_laser && hide_scanner <= 0" class="camera-scanner">
                    <div class="scanner-frame">
                        <qrcode-stream :camera="camera" @decode="getOrderNumberFromQRCode" @init="onInit"></qrcode-stream>
                        <div class="scanner-overlay-frame">
                            <div class="corner corner-tl"></div>
                            <div class="corner corner-tr"></div>
                            <div class="corner corner-bl"></div>
                            <div class="corner corner-br"></div>
                        </div>
                    </div>
                    <div class="scanner-instructions">
                        <i class="fas fa-qrcode"></i>
                        <h6 class="m-0">{{ trans('em.position_qr_code_frame') }}</h6>
                    </div>
                </div>
                
                <!-- Laser Scanner -->
                <div v-if="is_laser" class="laser-scanner">
                    <div class="laser-input-container">
                        <div class="laser-icon">
                            <i class="fas fa-barcode"></i>
                        </div>
                        <input ref="laserInput" 
                               v-model="laser_scanner" 
                               @change="getOrderNumberFromLaserInput" 
                               @blur="focusLaserInput" 
                               class="form-control laser-input" 
                               :placeholder="trans('em.scan_ticket_qrcode')" 
                               autofocus/>
                    </div>
                    <div class="laser-instructions">
                        <i class="fas fa-lightbulb"></i>
                        <p>{{ trans('em.scan_ticket_qrcode_laser') }}</p>
                    </div>
                </div>
                
                <!-- Error Message -->
                <div v-if="errorMessage" class="scanner-error">
                    <div class="error-alert">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>{{ errorMessage }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import mixinsFilters from '../../../../mixins';
import axios from 'axios';

export default {
    mixins:[
        mixinsFilters
    ],
    props: [
        'is_laser',
        'is_manual',
        'refresh_timer'
    ],
    data() {
        return {
            decodedContent  : '',
            errorMessage    : '',
            hide_scanner    : 0,
            booking         : [],
            camera: 'auto',
            scanSingle: 1,
            showResult: false,
            resultType: '', // 'error', 'warning', 'success'
            resultMessage: '',
            resultTimeout: null,
            laser_scanner: '',
            processing: false,
            resultData: {}, // <-- for structured result
            // Manual mode
            showManualDetails: false,
            manualData: {},
            manualOrderNumber: '',
            manualError: '',
        }
    },
    computed: {
        getTotalAttendees() {
            if (!this.resultData.tickets) return 0;
            return this.resultData.tickets.reduce((total, ticket) => {
                return total + (ticket.attendees && ticket.attendees.length > 0 ? ticket.attendees.length : 1);
            }, 0);
        },
        areAllAttendeesCheckedIn() {
            if (!this.manualData.tickets) return false;
            
            // For bulk bookings (is_bulk == 1), check if the booking itself is checked in
            if (this.manualData.is_bulk == 1) {
                return this.manualData.checkins && this.manualData.checkins.length > 0;
            }
            
            // For regular bookings, check individual attendees
            return this.manualData.tickets.every(ticket => {
                if (!ticket.attendees || ticket.attendees.length === 0) return false;
                return ticket.attendees.every(attendee => {
                    // Check if booking_id exists in checkins table
                    return this.manualData.checkins && this.manualData.checkins.some(checkin => 
                        checkin.booking_id === attendee.booking_id
                    );
                });
            });
        },
        getRemainingAttendeesCount() {
            if (!this.manualData.tickets) return 0;
            
            // For bulk bookings (is_bulk == 1), return 1 if not checked in, 0 if checked in
            if (this.manualData.is_bulk == 1) {
                return this.manualData.checkins && this.manualData.checkins.length > 0 ? 0 : 1;
            }
            
            // For regular bookings, count individual attendees
            let total = 0;
            this.manualData.tickets.forEach(ticket => {
                if (ticket.attendees && ticket.attendees.length > 0) {
                    ticket.attendees.forEach(attendee => {
                        // Check if booking_id exists in checkins table
                        const isCheckedIn = this.manualData.checkins && this.manualData.checkins.some(checkin => 
                            checkin.booking_id === attendee.booking_id
                        );
                        if (!isCheckedIn) total++;
                    });
                }
            });
            return total;
        },
        isAttendeeCheckedIn() {
            return (attendee) => {
                console.log(attendee, 'attendee hreree');
                console.log(this.manualData.checkins, 'this.manualData.checkins hreree');
                return this.manualData.checkins && this.manualData.checkins.some(checkin => 
                    checkin.booking_id === attendee.booking_id
                );
            };
        }
    },
    methods: {
        onInit(promise) {
            promise.then(() => {
                console.log('Successfully initilized! Ready for scanning now!')
            })
            .catch(error => {
                if (error.name === 'NotAllowedError') {
                    this.errorMessage = trans('em.camera_access_required');
                } else if (error.name === 'NotFoundError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else if (error.name === 'NotSupportedError') {
                    this.errorMessage = trans('em.camera_https_required');
                } else if (error.name === 'NotReadableError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else if (error.name === 'OverconstrainedError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else {
                    this.errorMessage = trans('em.camera_not_detected');
                }
            })
        },
        getOrderNumberFromQRCode(content) {
            if (this.showResult || this.processing || (this.is_manual && this.showManualDetails)) return;
            let order_number = '';
            if (this.isJSON(content)) {
                const parsed = JSON.parse(content);
                order_number = parsed.order_number || '';
            } else {
                order_number = content;
            }
            if (this.is_manual) {
                this.fetchManualDetails(order_number);
            } else {
                this.processOrderNumber(order_number);
            }
        },
        getOrderNumberFromLaserInput() {
            if (this.showResult || this.processing || (this.is_manual && this.showManualDetails)) return;
            let order_number = '';
            if (this.isJSON(this.laser_scanner)) {
                const parsed = JSON.parse(this.laser_scanner);
                order_number = parsed.order_number || '';
            } else {
                order_number = this.laser_scanner;
            }
            this.laser_scanner = '';
            if (this.is_manual) {
                this.fetchManualDetails(order_number);
            } else {
                this.processOrderNumber(order_number);
            }
            this.focusLaserInput();
        },
        processOrderNumber(order_number) {
            if (this.processing) return;
            // If order_number is empty or only whitespace, do not proceed
            if (!order_number || order_number.trim() === '') {
                return;
            }
            this.decodedContent = { order_number };
            this.processing = true;
            const payload = {
                order_number: order_number,
                scan_all: this.scanSingle
            };
            const post_url = route('eventmie.verify_and_checkin');
            axios.post(post_url, payload)
                .then(res => {
                    if (res.data.status === true) {
                        if (res.data.flag === 'success' || res.data.flag === 'warning') {
                            this.resultData = res.data;
                            this.showScanResult(res.data.flag === 'success' ? 'success' : 'warning', '');
                        } else {
                            this.resultData = {};
                            this.showScanResult('success', res.data.message);
                        }
                    } else if (res.data.flag === 'fail') {
                        this.resultData = {};
                        this.showScanResult('error', res.data.message || trans('em.unknown_error'));
                    } else {
                        this.resultData = {};
                        this.showScanResult('error', res.data.message || trans('em.unknown_error'));
                    }
                })
                .catch(error => {
                    let msg = trans('em.unknown_error');
                    this.resultData = {};
                    if (error.response && error.response.data) {
                        if (error.response.data.message) {
                            msg = error.response.data.message;
                        } else if (error.response.data.errors) {
                            const errors = error.response.data.errors;
                            msg = Object.values(errors).flat().join(' ');
                        }
                    }
                    this.showScanResult('error', msg);
                })
                .finally(() => {
                    this.processing = false;
                    this.focusLaserInput();
                });
        },
        fetchManualDetails(order_number) {
            if (this.processing) return;
            if (!order_number || order_number.trim() === '') {
                return;
            }
            this.processing = true;
            this.manualError = '';
            this.manualOrderNumber = order_number;
            const payload = {
                order_number: order_number,
                scan_all: this.scanSingle
            };
            const post_url = route('eventmie.get_booking_details');
            axios.post(post_url, payload)
                .then(res => {
                    if (res.data.status === true && res.data.flag === 'details') {
                        this.manualData = res.data;
                        this.showManualDetails = true;
                    } else {
                        this.manualData = {};
                        this.showManualDetails = false;
                        this.manualError = res.data.message || trans('em.unknown_error');
                        this.showScanResult('error', this.manualError);
                    }
                })
                .catch(error => {
                    let msg = trans('em.unknown_error');
                    this.manualData = {};
                    this.showManualDetails = false;
                    if (error.response && error.response.data) {
                        if (error.response.data.message) {
                            msg = error.response.data.message;
                        } else if (error.response.data.errors) {
                            const errors = error.response.data.errors;
                            msg = Object.values(errors).flat().join(' ');
                        }
                    }
                    this.manualError = msg;
                    this.showScanResult('error', msg);
                })
                .finally(() => {
                    this.processing = false;
                    this.focusLaserInput();
                });
        },
        verifyAndCheckinManual() {
            if (this.processing || !this.manualOrderNumber) return;
            this.processing = true;
            this.manualError = '';
            const payload = {
                order_number: this.manualOrderNumber,
                scan_all: this.scanSingle
            };
            const post_url = route('eventmie.verify_and_checkin');
            axios.post(post_url, payload)
                .then(res => {
                    if (res.data.status === true) {
                        this.resultData = res.data;
                        this.showManualDetails = false;
                        this.showScanResult(res.data.flag === 'success' ? 'success' : 'warning', '');
                    } else {
                        this.resultData = {};
                        this.showManualDetails = false;
                        this.showScanResult('error', res.data.message || trans('em.unknown_error'));
                    }
                })
                .catch(error => {
                    let msg = trans('em.unknown_error');
                    this.resultData = {};
                    this.showManualDetails = false;
                    if (error.response && error.response.data) {
                        if (error.response.data.message) {
                            msg = error.response.data.message;
                        } else if (error.response.data.errors) {
                            const errors = error.response.data.errors;
                            msg = Object.values(errors).flat().join(' ');
                        }
                    }
                    this.showScanResult('error', msg);
                })
                .finally(() => {
                    this.processing = false;
                    this.focusLaserInput();
                });
        },
        showScanResult(type, message) {
            this.showResult = true;
            this.resultType = type;
            this.resultMessage = message;
            this.hide_scanner = 1;
            this.showManualDetails = false;
            // Reset after 3 seconds
            clearTimeout(this.resultTimeout);
            this.resultTimeout = setTimeout(() => {
                this.showResult = false;
                this.resultType = '';
                this.resultMessage = '';
                this.resultData = {};
                this.hide_scanner = 0;
                this.showManualDetails = false;
                this.manualData = {};
                this.manualOrderNumber = '';
                this.manualError = '';
                this.focusLaserInput();
            }, this.refresh_timer);
        },
        isJSON(str) {
            try {
                const parsed = JSON.parse(str);
                return typeof parsed === 'object' && parsed !== null;
            } catch (e) {
                console.log(e, 'error');
                return false;
            }
        },
        focusLaserInput() {
            this.$nextTick(() => {
                if (this.is_laser && this.$refs.laserInput) {
                    this.$refs.laserInput.focus();
                }
            });
        },
        refreshPage() {
            window.location.reload();
        },
    },
    watch: {
        is_laser(newVal) {
            if (newVal) {
                this.focusLaserInput();
            }
        }
    },
    beforeDestroy() {
        clearTimeout(this.resultTimeout);
    },
    mounted() {
        if (this.is_laser) {
            this.focusLaserInput();
        }
    }
}
</script>