<template>
    <Head title="審核工作區 | Admin" />
    <AdminLayout title="審核工作區">
        <BookingWorkspace
            list-route="/admin/dashboard"
            :bookings="bookings"
            :filters="filters"
            :buildings="buildings"
            :periods="periods"
            :summary="summary"
            :tabs="WORKSPACE_STATUS_TABS.review"
            empty-text="目前沒有需要處理的申請"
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
    BookingWorkspaceSummary,
    BuildingOption,
    PaginatedData,
    Period,
} from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{
    bookings: PaginatedData<AdminBookingItem>;
    filters: BookingWorkspaceFilters;
    summary: BookingWorkspaceSummary;
    buildings: BuildingOption[];
    periods: Period[];
}>();
</script>
