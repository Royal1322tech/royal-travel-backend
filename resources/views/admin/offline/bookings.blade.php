                                'Cancellation' => $row->cancellation ?? null,
                                'Refund' => $row->refund ?? null,
                            ] as $label => $value)
                                <td data-label="{{ $label }}">
                                    @if($value === null || trim((string) $value) === '')
                                        <span class="ob-null">—</span>
                                    @else
                                        <span class="ob-badge ob-{{ $tone($value) }}">
                                            {{ $statusLabel($value) }}
                                        </span>
                                    @endif
                                </td>
                            @endforeach

                            <td data-label="Submitted (UTC)">
                                <div>
                                    <div class="ob-date">{{ $submittedAt->format('d M Y') }}</div>
                                    <div class="ob-time">{{ $submittedAt->format('H:i') }} UTC</div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="ob-empty">
                                <strong>No offline bookings</strong>
                                <span>Offline booking requests will appear here when submitted.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($rows->hasPages())
            <div class="ob-footer">{{ $rows->links() }}</div>
        @endif
    </section>
</div>
@endsection
