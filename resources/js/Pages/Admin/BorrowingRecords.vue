<template>
    <Head title="短期借用紀錄 | Admin" />
    <AdminLayout title="短期借用紀錄">
        <BookingWorkspace
            list-route="/admin/borrowing-records"
            :bookings="bookings"
            :filters="filters"
            :buildings="buildings"
            :periods="periods"
            :tabs="WORKSPACE_STATUS_TABS.records"
            empty-text="沒有符合條件的借用紀錄"
        />
    </AdminLayout>
</template>

<script setup lang="ts">
import { BookingWorkspace } from '@/components/admin/workspace';
import { WORKSPACE_STATUS_TABS } from '@/constants/bookingWorkspace';
import { AdminLayout } from '@/layouts';
import type {
    AdminBookingItem,
    BookingWorkspaceFilters,
    BuildingOption,
    PaginatedData,
    Period,
} from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{
    bookings: PaginatedData<AdminBookingItem>;
    filters: BookingWorkspaceFilters;
    buildings: BuildingOption[];
    periods: Period[];
}>();
</script>
