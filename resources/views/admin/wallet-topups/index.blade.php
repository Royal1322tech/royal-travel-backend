                                                   maxlength="2000"
                                                   placeholder="Enter rejection reason">
                                        </div>
                                        <div class="wt-review-buttons">
                                            <button type="submit" name="decision" value="approve"
                                                    class="wt-button wt-approve"
                                                    onclick="return confirm('Approve simulated credit?')">
                                                Approve
                                            </button>
                                            <button type="submit" name="decision" value="reject"
                                                    class="wt-button wt-reject">
                                                Reject
                                            </button>
                                        </div>
                                    </form>
                                @else
                                    <span class="wt-missing">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="wt-empty">
                                <strong>No top-up requests</strong>
                                <span>Submitted bank transfer requests will appear here.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($rows->hasPages())
            <div class="wt-footer">{{ $rows->links() }}</div>
        @endif
    </section>
</div>

@endsection
